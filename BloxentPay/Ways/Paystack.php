<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Paystack extends Way
{
    public const string NAME = 'Paystack';

    public const string HELP = 'Paystack, Settings, API keys: the secret key. It begins with sk_test or sk_live, and that decides.';

    public const array FIELDS = ['key' => ['Secret key', true, '']];

    public const array MONEYS = ['NGN', 'GHS', 'ZAR', 'KES', 'USD'];

    public const array BASE = ['https://api.paystack.co', 'https://api.paystack.co'];

    public const bool TOLD = true;

    protected function door(): PendingRequest
    {
        return $this->plain()->withToken($this->on('key'));
    }

    public function make(Payment $one, array $who): array
    {
        $is = $this->ask('post', '/transaction/initialize', ['email' => $who['mail'], 'amount' => self::small($one->amount, $one->currency), 'currency' => $one->currency, 'reference' => $one->ours, 'callback_url' => Till::home($one)]);

        return [$one->ours, self::link(data_get($is, 'data.authorization_url'))];
    }

    public function look(Payment $one): array
    {
        $is = data_get($this->ask('get', '/transaction/verify/'.$one->ours), 'data', []);

        return match ($is['status'] ?? '') {
            'success' => ['paid', self::large($is['amount'] ?? null, $one->currency), $is['currency'] ?? null],
            'processing', 'queued' => ['busy'],
            'reversed' => ['failed'],
            default => ['open'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        $this->ask('post', '/refund', ['transaction' => $one->ours, 'amount' => self::small($amount, $one->currency)]);
    }

    public function test(): void
    {
        $this->ask('get', '/balance');
    }
}
