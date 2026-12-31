<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Refused;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Midtrans extends Way
{
    public const string NAME = 'Midtrans';

    public const string HELP = 'Midtrans, Settings, Access keys: the server key. The sandbox has a key of its own.';

    public const array FIELDS = ['key' => ['Server key', true, '']];

    public const array MONEYS = ['IDR'];

    public const array BASE = ['https://api.midtrans.com/v2', 'https://api.sandbox.midtrans.com/v2'];

    public const int MINUTES = 1440;

    protected function door(): PendingRequest
    {
        return $this->plain()->withBasicAuth($this->on('key'), '');
    }

    public function make(Payment $one, array $who): array
    {
        $door = $this->door()->baseUrl($this->testing() ? 'https://app.sandbox.midtrans.com/snap/v1' : 'https://app.midtrans.com/snap/v1')->withHeaders(['X-Override-Notification' => Till::told($one)]);
        $is = $this->ask('post', '/transactions', ['transaction_details' => ['order_id' => $one->ours, 'gross_amount' => self::whole($one)], 'customer_details' => ['first_name' => $who['first'], 'last_name' => $who['last'], 'email' => $who['mail']], 'callbacks' => ['finish' => Till::home($one)]], $door);

        return [$one->ours, self::link($is['redirect_url'] ?? null)];
    }

    public function look(Payment $one): array
    {
        try {
            $is = $this->ask('get', "/$one->ours/status");
        } catch (Refused $e) {
            // Unknown there until the customer has chosen how to pay.
            return $e->getCode() === 404 ? ['open'] : throw $e;
        }
        $state = $is['transaction_status'] ?? '';
        if ($state === 'settlement' || ($state === 'capture' && ($is['fraud_status'] ?? 'accept') === 'accept')) {
            return ['paid', is_numeric($is['gross_amount'] ?? null) ? (float) $is['gross_amount'] : null, $is['currency'] ?? 'IDR'];
        }

        return match ($state) {
            'capture' => ['busy'],
            'cancel', 'expire', 'failure' => ['failed'],
            default => ['open'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        $is = $this->ask('post', "/$one->ours/refund", ['refund_key' => 'r'.Str::lower(Str::random(20)), 'amount' => (int) round($amount), 'reason' => 'Refund by the shop']);
        // They answer 200 even when it did not work, and say so inside.
        if (! str_starts_with((string) ($is['status_code'] ?? ''), '2')) {
            throw new Refused('Midtrans said: '.Str::limit((string) ($is['status_message'] ?? 'no'), 200));
        }
    }

    public function test(): void
    {
        $is = $this->probe('/bxtest'.Str::lower(Str::random(8)).'/status');
        if (in_array((string) ($is['status_code'] ?? ''), ['401', '403'], true)) {
            throw new Refused('Midtrans does not take the key.');
        }
    }
}
