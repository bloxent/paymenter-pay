<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

/** Sells in its own name and takes care of the sales tax of every country. */
class Paddle extends Way
{
    public const string NAME = 'Paddle';

    public const string HELP = 'Paddle, Developer tools, Authentication: an API key and a client-side token. Checkout settings: let this shop be approved as a website and set a default payment link. A refund has to be allowed by Paddle and can take a while.';

    public const array FIELDS = ['key' => ['API key', true, ''], 'token' => ['Client-side token', false, 'Begins with live_ or test_.'], 'tax' => ['Tax category', false, 'As it is called at Paddle. Empty: standard.']];

    public const array MONEYS = ['USD', 'EUR', 'GBP', 'JPY', 'AUD', 'CAD', 'CHF', 'HKD', 'SGD', 'SEK', 'ARS', 'BRL', 'CNY', 'COP', 'CZK', 'DKK', 'HUF', 'ILS', 'INR', 'KRW', 'MXN', 'NOK', 'NZD', 'PLN', 'THB', 'TRY', 'TWD', 'UAH', 'VND', 'ZAR'];

    public const array BASE = ['https://api.paddle.com', 'https://sandbox-api.paddle.com'];

    public const bool TOLD = true;

    protected function door(): PendingRequest
    {
        return $this->plain()->withToken($this->on('key'));
    }

    public function make(Payment $one, array $who): array
    {
        $is = data_get($this->ask('post', '/transactions', ['items' => [['quantity' => 1, 'price' => ['name' => $who['title'], 'description' => $who['title'], 'tax_mode' => 'internal', 'unit_price' => ['amount' => (string) self::small($one->amount, $one->currency), 'currency_code' => $one->currency], 'quantity' => ['minimum' => 1, 'maximum' => 1], 'product' => ['name' => $who['title'], 'tax_category' => $this->on('tax') ?: 'standard']]]], 'currency_code' => $one->currency, 'custom_data' => ['payment' => $one->ours], 'checkout' => ['url' => route('bxpay.page', ['ours' => $one->ours])]]), 'data', []);

        return [self::id($is['id'] ?? null), self::link(data_get($is, 'checkout.url'))];
    }

    /** @return array{0: string, 1: bool} what the page of Paddle needs */
    public function page(): array
    {
        return [$this->on('token'), $this->testing()];
    }

    public function look(Payment $one): array
    {
        $is = data_get($this->ask('get', '/transactions/'.$one->theirs), 'data', []);

        return match ($is['status'] ?? '') {
            'paid', 'completed' => ['paid', self::large(data_get($is, 'details.totals.total'), $one->currency), $is['currency_code'] ?? null, ['item' => (string) data_get($is, 'details.line_items.0.id')]],
            'canceled' => ['failed'],
            default => ['open'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        $this->ask('post', '/adjustments', ['action' => 'refund', 'transaction_id' => $one->theirs, 'reason' => 'Refund by the shop'] + ($amount + 0.001 >= $one->amount
            ? ['type' => 'full']
            : ['type' => 'partial', 'items' => [['item_id' => $one->extra['item'] ?? '', 'type' => 'partial', 'amount' => (string) self::small($amount, $one->currency)]]]));
    }

    public function test(): void
    {
        $this->ask('get', '/transactions', ['per_page' => 1]);
    }
}
