<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Mercadopago extends Way
{
    public const string NAME = 'Mercado Pago';

    public const string HELP = 'Mercado Pago, Your integrations, your application, Production or test credentials: the access token. It decides whether it is a test, and in which country and money you sell.';

    public const array FIELDS = ['key' => ['Access token', true, '']];

    public const array MONEYS = ['ARS', 'BRL', 'CLP', 'COP', 'MXN', 'PEN', 'UYU'];

    public const array BASE = ['https://api.mercadopago.com', 'https://api.mercadopago.com'];

    protected function door(): PendingRequest
    {
        return $this->plain()->withToken($this->on('key'));
    }

    public function make(Payment $one, array $who): array
    {
        $home = Till::home($one);
        $is = $this->ask('post', '/checkout/preferences', ['items' => [['id' => $one->ours, 'title' => $who['title'], 'quantity' => 1, 'unit_price' => self::digits($one->currency) === 0 ? self::whole($one) : $one->amount, 'currency_id' => $one->currency]], 'payer' => ['name' => $who['first'], 'surname' => $who['last'], 'email' => $who['mail']], 'back_urls' => ['success' => $home, 'pending' => $home, 'failure' => $home], 'auto_return' => 'approved', 'notification_url' => Till::told($one), 'external_reference' => $one->ours]);

        return [self::id($is['id'] ?? null), self::link($is['init_point'] ?? null)];
    }

    public function look(Payment $one): array
    {
        $all = collect((array) ($this->ask('get', '/v1/payments/search', ['external_reference' => $one->ours])['results'] ?? []))->where('external_reference', $one->ours);
        if ($is = $all->firstWhere('status', 'approved')) {
            return ['paid', is_numeric($is['transaction_amount'] ?? null) ? (float) $is['transaction_amount'] : null, $is['currency_id'] ?? null, ['payment' => (string) ($is['id'] ?? '')]];
        }

        return $all->contains(fn (array $is): bool => in_array($is['status'] ?? '', ['in_process', 'authorized'], true)) ? ['busy'] : ['open'];
    }

    public function back(Payment $one, float $amount): void
    {
        $this->ask('post', '/v1/payments/'.self::id($one->extra['payment'] ?? null).'/refunds', ['amount' => $amount], $this->door()->withHeaders(['X-Idempotency-Key' => (string) Str::uuid()]));
    }

    public function test(): void
    {
        $this->ask('get', '/v1/payments/search', ['limit' => 1]);
    }
}
