<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Hitpay extends Way
{
    public const string NAME = 'HitPay';

    public const string HELP = 'HitPay, Settings, Payment gateway, API keys. The sandbox has a key of its own.';

    public const array FIELDS = ['key' => ['API key', true, '']];

    public const array BASE = ['https://api.hit-pay.com/v1', 'https://api.sandbox.hit-pay.com/v1'];

    protected function door(): PendingRequest
    {
        return $this->plain()->withHeaders(['X-BUSINESS-API-KEY' => $this->on('key'), 'X-Requested-With' => 'XMLHttpRequest']);
    }

    public function make(Payment $one, array $who): array
    {
        $is = $this->ask('post', '/payment-requests', ['amount' => $one->amount, 'currency' => $one->currency, 'email' => $who['mail'], 'name' => trim($who['first'].' '.$who['last']), 'purpose' => $who['title'], 'reference_number' => $one->ours, 'redirect_url' => Till::home($one), 'webhook' => Till::told($one), 'allow_repeated_payments' => false, 'send_email' => false, 'send_sms' => false]);

        return [self::id($is['id'] ?? null), self::link($is['url'] ?? null)];
    }

    public function look(Payment $one): array
    {
        $is = $this->ask('get', '/payment-requests/'.$one->theirs);

        return match ($is['status'] ?? '') {
            'completed' => ['paid', is_numeric($is['amount'] ?? null) ? (float) $is['amount'] : null, $is['currency'] ?? null, ['payment' => (string) (collect((array) ($is['payments'] ?? []))->firstWhere('status', 'succeeded')['id'] ?? '')]],
            'failed', 'expired', 'canceled' => ['failed'],
            default => ['open'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        $this->ask('post', '/refund', ['payment_id' => self::id($one->extra['payment'] ?? null), 'amount' => $amount]);
    }

    public function test(): void
    {
        $this->ask('get', '/payment-requests');
    }
}
