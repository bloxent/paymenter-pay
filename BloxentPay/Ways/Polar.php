<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Refused;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

/** Sells in its own name and takes care of the sales tax of every country. */
class Polar extends Way
{
    public const string NAME = 'Polar';

    public const string HELP = 'Polar, Settings, Developers: a token with the rights checkouts:write, checkouts:read, orders:read and refunds:write. Make one product, for example Hosting, and copy its ID. The price of every bill goes along by itself.';

    public const array FIELDS = ['key' => ['Access token', true, ''], 'product' => ['Product ID', false, '']];

    public const array BASE = ['https://api.polar.sh/v1', 'https://sandbox-api.polar.sh/v1'];

    public const bool TOLD = true;

    protected function door(): PendingRequest
    {
        return $this->plain()->withToken($this->on('key'));
    }

    public function make(Payment $one, array $who): array
    {
        $product = $this->on('product');
        $is = $this->ask('post', '/checkouts/', ['products' => [$product], 'prices' => [$product => [['amount_type' => 'fixed', 'price_amount' => self::small($one->amount, $one->currency), 'price_currency' => strtolower($one->currency), 'tax_behavior' => 'inclusive']]], 'currency' => strtolower($one->currency), 'customer_email' => $who['mail'], 'allow_discount_codes' => false, 'success_url' => Till::home($one), 'metadata' => ['payment' => $one->ours]]);

        return [self::id($is['id'] ?? null), self::link($is['url'] ?? null)];
    }

    public function look(Payment $one): array
    {
        $is = $this->ask('get', '/checkouts/'.$one->theirs);

        return match ($is['status'] ?? '') {
            'succeeded' => ['paid', self::large($is['total_amount'] ?? null, $one->currency), $is['currency'] ?? null],
            'confirmed' => ['busy'],
            'expired', 'failed' => ['failed'],
            default => ['open'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        $order = data_get($this->ask('get', '/orders/', ['checkout_id' => $one->theirs]), 'items.0', []);
        $all = (int) ($order['total_amount'] ?? 0);
        if ($all < 1) {
            throw new Refused('Polar does not show the order of this payment yet.');
        }
        // They count without the tax and add its share by themselves.
        $net = (int) round(self::small($amount, $one->currency) * (int) ($order['net_amount'] ?? $all) / $all);
        $this->ask('post', '/refunds/', ['order_id' => self::id($order['id'] ?? null), 'reason' => 'customer_request', 'amount' => max(1, min($net, (int) ($order['refundable_amount'] ?? $net)))]);
    }

    public function test(): void
    {
        $this->ask('get', '/products/'.rawurlencode($this->on('product')));
    }
}
