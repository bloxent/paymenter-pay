<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Coingate extends Way
{
    public const string NAME = 'CoinGate';

    public const string HELP = 'CoinGate, API, Apps: a token. The sandbox is an account of its own. Refunds need the address of the customer, so they are done at CoinGate.';

    public const array FIELDS = ['key' => ['API token', true, ''], 'keep' => ['You receive', false, 'EUR, USD, BTC, or DO_NOT_CONVERT. Empty: as your account says']];

    public const array BASE = ['https://api.coingate.com/v2', 'https://api-sandbox.coingate.com/v2'];

    public const bool REFUNDS = false;

    protected function door(): PendingRequest
    {
        return $this->plain()->withToken($this->on('key'));
    }

    public function make(Payment $one, array $who): array
    {
        $is = $this->ask('post', '/orders', array_filter(['order_id' => $one->ours, 'price_amount' => $one->amount, 'price_currency' => $one->currency, 'receive_currency' => strtoupper($this->on('keep')), 'title' => Str::limit($who['title'], 140, ''), 'callback_url' => Till::told($one), 'success_url' => Till::home($one), 'cancel_url' => Till::home($one)]));

        return [self::id($is['id'] ?? null), self::link($is['payment_url'] ?? null)];
    }

    public function look(Payment $one): array
    {
        $is = $this->ask('get', '/orders/'.$one->theirs);

        return match ($is['status'] ?? '') {
            'paid' => ['paid', is_numeric($is['price_amount'] ?? null) ? (float) $is['price_amount'] : null, $is['price_currency'] ?? null],
            'confirming' => ['busy'],
            'invalid', 'expired', 'canceled' => ['failed'],
            default => ['open'],
        };
    }

    public function test(): void
    {
        $this->ask('get', '/orders', ['per_page' => 1]);
    }
}
