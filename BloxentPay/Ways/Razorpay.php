<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Razorpay extends Way
{
    public const string NAME = 'Razorpay';

    public const string HELP = 'Razorpay, Account and settings, API keys. Test and live have keys of their own, and the key decides. Money of other countries has to be turned on there.';

    public const array FIELDS = ['key' => ['Key ID', false, ''], 'secret' => ['Key secret', true, '']];

    public const array BASE = ['https://api.razorpay.com/v1', 'https://api.razorpay.com/v1'];

    public const bool TOLD = true;

    protected function door(): PendingRequest
    {
        return $this->plain()->withBasicAuth($this->on('key'), $this->on('secret'));
    }

    public function make(Payment $one, array $who): array
    {
        $is = $this->ask('post', '/payment_links', ['amount' => self::small($one->amount, $one->currency), 'currency' => $one->currency, 'accept_partial' => false, 'reference_id' => $one->ours, 'description' => $who['title'], 'expire_by' => $one->until->timestamp, 'customer' => array_filter(['name' => trim($who['first'].' '.$who['last']), 'email' => $who['mail'], 'contact' => $who['phone']]), 'notify' => ['sms' => false, 'email' => false], 'callback_url' => Till::home($one), 'callback_method' => 'get']);

        return [self::id($is['id'] ?? null), self::link($is['short_url'] ?? null)];
    }

    public function look(Payment $one): array
    {
        $is = $this->ask('get', '/payment_links/'.$one->theirs);

        return match ($is['status'] ?? '') {
            'paid' => ['paid', self::large($is['amount_paid'] ?? null, $one->currency), $is['currency'] ?? null, ['payment' => (string) data_get($is, 'payments.0.payment_id')]],
            'expired', 'cancelled' => ['failed'],
            default => ['open'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        $this->ask('post', '/payments/'.self::id($one->extra['payment'] ?? null).'/refund', ['amount' => self::small($amount, $one->currency)]);
    }

    public function test(): void
    {
        $this->ask('get', '/payment_links', ['count' => 1]);
    }
}
