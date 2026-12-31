<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Cashfree extends Way
{
    public const string NAME = 'Cashfree';

    public const string HELP = 'Cashfree, Developers, API keys of the payment gateway. Payment links have to be turned on. For refunds, Cashfree wants to know the address of your server.';

    public const array FIELDS = ['key' => ['Client ID', false, ''], 'secret' => ['Client secret', true, ''], 'phone' => ['Phone number to send', false, 'Cashfree insists on one. This is sent when the customer has none in the account.']];

    public const array MONEYS = ['INR'];

    public const array BASE = ['https://api.cashfree.com/pg', 'https://sandbox.cashfree.com/pg'];

    protected function door(): PendingRequest
    {
        return $this->plain()->withHeaders(['x-client-id' => $this->on('key'), 'x-client-secret' => $this->on('secret'), 'x-api-version' => '2026-01-01']);
    }

    public function make(Payment $one, array $who): array
    {
        $is = $this->ask('post', '/links', ['link_id' => $one->ours, 'link_amount' => $one->amount, 'link_currency' => $one->currency, 'link_purpose' => $who['title'], 'customer_details' => ['customer_phone' => $this->phone($who), 'customer_email' => $who['mail'], 'customer_name' => trim($who['first'].' '.$who['last'])], 'link_partial_payments' => false, 'link_expiry_time' => $one->until->toIso8601String(), 'link_notify' => ['send_sms' => false, 'send_email' => false], 'link_meta' => ['return_url' => Till::home($one), 'notify_url' => Till::told($one)]]);

        return [$one->ours, self::link($is['link_url'] ?? null)];
    }

    public function look(Payment $one): array
    {
        $is = $this->ask('get', '/links/'.$one->ours);

        return match ($is['link_status'] ?? '') {
            'PAID' => ['paid', is_numeric($is['link_amount_paid'] ?? null) ? (float) $is['link_amount_paid'] : null, $is['link_currency'] ?? null],
            'EXPIRED', 'CANCELLED' => ['failed'],
            default => ['open'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        $order = collect($this->ask('get', "/links/$one->ours/orders"))->firstWhere('order_status', 'PAID');
        $this->ask('post', '/orders/'.self::id($order['order_id'] ?? null).'/refunds', ['refund_amount' => $amount, 'refund_id' => 'r'.Str::lower(Str::random(24))]);
    }

    public function test(): void
    {
        $this->probe('/links/bxtest'.Str::lower(Str::random(8)));
    }
}
