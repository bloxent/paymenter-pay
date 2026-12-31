<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Square extends Way
{
    public const string NAME = 'Square';

    public const string HELP = 'Square Developer, your application, Credentials: the access token. Locations: the number of the shop that sells. It takes only the money of its country.';

    public const array FIELDS = ['key' => ['Access token', true, ''], 'location' => ['Location ID', false, '']];

    public const array MONEYS = ['USD', 'CAD', 'GBP', 'EUR', 'AUD', 'JPY'];

    public const array BASE = ['https://connect.squareup.com/v2', 'https://connect.squareupsandbox.com/v2'];

    public const bool TOLD = true;

    protected function door(): PendingRequest
    {
        return $this->plain()->withToken($this->on('key'));
    }

    public function make(Payment $one, array $who): array
    {
        $is = data_get($this->ask('post', '/online-checkout/payment-links', ['idempotency_key' => $one->ours, 'quick_pay' => ['name' => $who['title'], 'price_money' => ['amount' => self::small($one->amount, $one->currency), 'currency' => $one->currency], 'location_id' => $this->on('location')], 'checkout_options' => ['redirect_url' => Till::home($one)], 'payment_note' => $one->ours]), 'payment_link', []);

        return [self::id($is['order_id'] ?? null), self::link($is['url'] ?? null)];
    }

    public function look(Payment $one): array
    {
        $order = data_get($this->ask('get', '/orders/'.$one->theirs), 'order', []);
        $payment = data_get($order, 'tenders.0.payment_id') ?? data_get($order, 'tenders.0.id');
        if (! $payment) {
            return ($order['state'] ?? '') === 'CANCELED' ? ['failed'] : ['open'];
        }
        $is = data_get($this->ask('get', '/payments/'.self::id($payment)), 'payment', []);

        return match ($is['status'] ?? '') {
            'COMPLETED' => ['paid', self::large(data_get($is, 'amount_money.amount'), $one->currency), data_get($is, 'amount_money.currency'), ['payment' => (string) $payment]],
            'APPROVED', 'PENDING' => ['busy'],
            // On the same page the customer may try again.
            default => ['open'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        $this->ask('post', '/refunds', ['idempotency_key' => Str::lower(Str::random(32)), 'payment_id' => $one->extra['payment'] ?? '', 'amount_money' => ['amount' => self::small($amount, $one->currency), 'currency' => $one->currency]]);
    }

    public function test(): void
    {
        $this->ask('get', '/locations/'.rawurlencode($this->on('location') ?: 'main'));
    }
}
