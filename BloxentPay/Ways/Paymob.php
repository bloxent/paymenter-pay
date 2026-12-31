<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Refused;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Paymob extends Way
{
    public const string NAME = 'Paymob';

    public const string HELP = 'Paymob, Settings, API keys: all three keys. Payment integrations: the numbers of the ways to pay, one or several with commas. Test and live have numbers and keys of their own.';

    public const array FIELDS = ['region' => ['Country', false, 'egypt, saudi or emirates'], 'key' => ['Secret key', true, ''], 'public' => ['Public key', false, ''], 'api' => ['API key', true, 'To ask whether a payment arrived.'], 'ways' => ['Integration IDs', false, 'For example 4569876, 4569877'], 'phone' => ['Phone number to send', false, 'Paymob insists on one. This is sent when the customer has none in the account.']];

    public const array MONEYS = ['EGP', 'SAR', 'AED', 'USD', 'EUR', 'GBP'];

    public const array REGIONS = ['egypt' => 'https://accept.paymob.com', 'saudi' => 'https://ksa.paymob.com', 'emirates' => 'https://uae.paymob.com'];

    protected function base(): string
    {
        return self::REGIONS[$this->on('region')] ?? self::REGIONS['egypt'];
    }

    protected function door(): PendingRequest
    {
        return $this->plain()->withHeaders(['Authorization' => 'Token '.$this->on('key')]);
    }

    public function make(Payment $one, array $who): array
    {
        $ways = array_map('intval', array_filter(preg_split('/\D+/', $this->on('ways'))));
        $cents = self::small($one->amount, $one->currency);
        $is = $this->ask('post', '/v1/intention/', ['amount' => $cents, 'currency' => $one->currency, 'payment_methods' => $ways, 'items' => [['name' => $who['title'], 'amount' => $cents, 'description' => $who['title'], 'quantity' => 1]], 'billing_data' => ['first_name' => $who['first'], 'last_name' => $who['last'], 'email' => $who['mail'], 'phone_number' => $this->phone($who)], 'special_reference' => $one->ours, 'expiration' => static::MINUTES * 60, 'notification_url' => Till::told($one), 'redirection_url' => Till::home($one)]);
        $secret = self::id($is['client_secret'] ?? null);

        return [self::id($is['intention_order_id'] ?? null), $this->base().'/unifiedcheckout/?'.http_build_query(['publicKey' => $this->on('public'), 'clientSecret' => $secret])];
    }

    public function look(Payment $one): array
    {
        $token = $this->ask('post', '/api/auth/tokens', ['api_key' => $this->on('api')], $this->plain())['token'] ?? '';
        $order = $this->ask('get', '/api/ecommerce/orders/'.$one->theirs, ['token' => $token], $this->plain());
        foreach ((array) ($order['transactions'] ?? []) as $is) {
            if (($is['success'] ?? false) === true && ($is['pending'] ?? true) === false && ($is['is_voided'] ?? false) !== true) {
                return ['paid', self::large($is['amount_cents'] ?? null, $one->currency), $is['currency'] ?? null, ['payment' => (string) ($is['id'] ?? '')]];
            }
        }

        return ['open'];
    }

    public function back(Payment $one, float $amount): void
    {
        $this->ask('post', '/api/acceptance/void_refund/refund', ['transaction_id' => $one->extra['payment'] ?? '', 'amount_cents' => self::small($amount, $one->currency)]);
    }

    public function test(): void
    {
        if (empty($this->ask('post', '/api/auth/tokens', ['api_key' => $this->on('api')], $this->plain())['token'])) {
            throw new Refused('Paymob does not take the API key.');
        }
    }
}
