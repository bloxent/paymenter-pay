<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Revolut extends Way
{
    public const string NAME = 'Revolut';

    public const string HELP = 'Revolut Business, Merchant, API: copy the secret key. The sandbox has keys of its own.';

    public const array FIELDS = ['key' => ['Secret key', true, '']];

    public const array BASE = ['https://merchant.revolut.com/api', 'https://sandbox-merchant.revolut.com/api'];

    public const bool TOLD = true;

    protected function door(): PendingRequest
    {
        return $this->plain()->withToken($this->on('key'))->withHeaders(['Revolut-Api-Version' => '2026-10-06']);
    }

    public function make(Payment $one, array $who): array
    {
        $is = $this->ask('post', '/orders', ['amount' => self::small($one->amount, $one->currency), 'currency' => $one->currency, 'description' => $who['title'], 'redirect_url' => Till::home($one), 'customer' => ['email' => $who['mail']], 'metadata' => ['payment' => $one->ours]]);

        return [self::id($is['id'] ?? null), self::link($is['checkout_url'] ?? null)];
    }

    public function look(Payment $one): array
    {
        $is = $this->ask('get', '/orders/'.$one->theirs);

        return match ($is['state'] ?? '') {
            'completed' => ['paid', self::large($is['amount'] ?? null, $one->currency), $is['currency'] ?? null],
            'processing', 'authorised' => ['busy'],
            'cancelled', 'failed' => ['failed'],
            default => ['open'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        $this->ask('post', "/orders/$one->theirs/refund", ['amount' => self::small($amount, $one->currency), 'currency' => $one->currency]);
    }

    public function test(): void
    {
        $this->ask('get', '/webhooks');
    }
}
