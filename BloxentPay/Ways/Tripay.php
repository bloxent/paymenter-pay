<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Refused;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Tripay extends Way
{
    public const string NAME = 'Tripay';

    public const string HELP = 'Tripay, Merchant, Detail: code, API key and private key. The channel is one way to pay, for example QRIS or BRIVA. For several, make several entries.';

    public const array FIELDS = ['code' => ['Merchant code', false, ''], 'key' => ['API key', true, ''], 'secret' => ['Private key', true, ''], 'channel' => ['Channel', false, 'QRIS, BRIVA, BCAVA, OVO and so on']];

    public const array MONEYS = ['IDR'];

    public const array BASE = ['https://tripay.co.id/api', 'https://tripay.co.id/api-sandbox'];

    public const bool REFUNDS = false;

    public const int MINUTES = 1440;

    protected function door(): PendingRequest
    {
        return $this->plain()->withToken($this->on('key'));
    }

    public function make(Payment $one, array $who): array
    {
        $sum = self::whole($one);
        $is = $this->ask('post', '/transaction/create', ['method' => strtoupper($this->on('channel') ?: 'QRIS'), 'merchant_ref' => $one->ours, 'amount' => $sum, 'customer_name' => trim($who['first'].' '.$who['last']), 'customer_email' => $who['mail'], 'customer_phone' => $who['phone'], 'order_items' => [['name' => $who['title'], 'price' => $sum, 'quantity' => 1]], 'callback_url' => Till::told($one), 'return_url' => Till::home($one), 'expired_time' => $one->until->timestamp, 'signature' => hash_hmac('sha256', $this->on('code').$one->ours.$sum, $this->on('secret'))]);

        return [self::id(data_get($is, 'data.reference')), self::link(data_get($is, 'data.checkout_url'))];
    }

    public function look(Payment $one): array
    {
        $is = data_get($this->ask('get', '/transaction/detail', ['reference' => $one->theirs]), 'data', []);

        return match ($is['status'] ?? '') {
            'PAID' => ['paid', is_numeric($is['amount'] ?? null) ? (float) $is['amount'] : null, 'IDR'],
            'FAILED', 'EXPIRED', 'REFUND' => ['failed'],
            default => ['open'],
        };
    }

    public function thanks(): string
    {
        return '{"success":true}';
    }

    public function test(): void
    {
        if (($this->ask('get', '/merchant/payment-channel')['success'] ?? false) !== true) {
            throw new Refused('Tripay does not take the key.');
        }
    }
}
