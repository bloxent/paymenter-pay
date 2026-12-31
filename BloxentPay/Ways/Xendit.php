<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Xendit extends Way
{
    public const string NAME = 'Xendit';

    public const string HELP = 'Xendit, Settings, API keys: a secret key that may write Money-in products. It begins with xnd_development or xnd_production, and that decides.';

    public const array FIELDS = ['key' => ['Secret key', true, '']];

    public const array MONEYS = ['IDR', 'PHP', 'THB', 'VND', 'MYR', 'SGD', 'USD'];

    public const array BASE = ['https://api.xendit.co', 'https://api.xendit.co'];

    public const bool TOLD = true;

    protected function door(): PendingRequest
    {
        return $this->plain()->withBasicAuth($this->on('key'), '');
    }

    public function make(Payment $one, array $who): array
    {
        $is = $this->ask('post', '/v2/invoices', ['external_id' => $one->ours, 'amount' => in_array($one->currency, ['IDR', 'VND'], true) ? self::whole($one) : $one->amount, 'currency' => $one->currency, 'payer_email' => $who['mail'], 'description' => $who['title'], 'invoice_duration' => static::MINUTES * 60, 'success_redirect_url' => Till::home($one), 'failure_redirect_url' => Till::home($one)]);

        return [self::id($is['id'] ?? null), self::link($is['invoice_url'] ?? null)];
    }

    public function look(Payment $one): array
    {
        $is = $this->ask('get', '/v2/invoices/'.$one->theirs);
        $paid = $is['paid_amount'] ?? $is['amount'] ?? null;

        return match ($is['status'] ?? '') {
            'PAID', 'SETTLED' => ['paid', is_numeric($paid) ? (float) $paid : null, $is['currency'] ?? null],
            'EXPIRED' => ['failed'],
            default => ['open'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        $this->ask('post', '/refunds', ['invoice_id' => $one->theirs, 'amount' => $amount, 'reason' => 'REQUESTED_BY_CUSTOMER'], $this->door()->withHeaders(['idempotency-key' => (string) Str::uuid()]));
    }

    public function test(): void
    {
        $this->ask('get', '/v2/invoices', ['limit' => 1]);
    }
}
