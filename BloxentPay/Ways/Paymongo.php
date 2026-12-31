<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Paymongo extends Way
{
    public const string NAME = 'PayMongo';

    public const string HELP = 'PayMongo, Settings, Developers: the secret key. It begins with sk_test or sk_live, and that decides. Ways to pay that are not turned on in your account make the page fail.';

    public const array FIELDS = ['key' => ['Secret key', true, ''], 'ways' => ['Ways to pay', false, 'With commas: qrph, card, gcash, grab_pay, paymaya. Empty: qrph']];

    public const array MONEYS = ['PHP'];

    public const array BASE = ['https://api.paymongo.com', 'https://api.paymongo.com'];

    public const bool TOLD = true;

    protected function door(): PendingRequest
    {
        return $this->plain()->withBasicAuth($this->on('key'), '');
    }

    public function make(Payment $one, array $who): array
    {
        $ways = array_values(array_filter(preg_split('/[^a-z_]+/', strtolower($this->on('ways'))))) ?: ['qrph'];
        $is = data_get($this->ask('post', '/v2/checkout_sessions', ['data' => ['attributes' => ['line_items' => [['name' => $who['title'], 'amount' => self::small($one->amount, 'PHP'), 'currency' => 'PHP', 'quantity' => 1]], 'payment_method_types' => $ways, 'success_url' => Till::home($one), 'cancel_url' => Till::home($one), 'reference_number' => $one->ours]]]), 'data', []);

        return [self::id($is['id'] ?? null), self::link(data_get($is, 'attributes.checkout_url'))];
    }

    public function look(Payment $one): array
    {
        $is = data_get($this->ask('get', '/v1/checkout_sessions/'.$one->theirs), 'data.attributes', []);
        foreach ((array) ($is['payments'] ?? []) as $pay) {
            if (data_get($pay, 'attributes.status') === 'paid') {
                return ['paid', self::large(data_get($pay, 'attributes.amount'), 'PHP'), data_get($pay, 'attributes.currency'), ['payment' => (string) ($pay['id'] ?? '')]];
            }
        }

        return ($is['status'] ?? '') === 'expired' ? ['failed'] : ['open'];
    }

    public function back(Payment $one, float $amount): void
    {
        $this->ask('post', '/v1/refunds', ['data' => ['attributes' => ['amount' => self::small($amount, 'PHP'), 'payment_id' => $one->extra['payment'] ?? '', 'reason' => 'others']]]);
    }

    public function test(): void
    {
        $this->ask('get', '/v1/webhooks');
    }
}
