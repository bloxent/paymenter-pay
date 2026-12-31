<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Refused;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Iyzico extends Way
{
    public const string NAME = 'iyzico';

    public const string HELP = 'iyzico, Settings, Merchant settings: API key and secret key. The sandbox has keys of its own.';

    public const array FIELDS = ['key' => ['API key', false, ''], 'secret' => ['Secret key', true, ''], 'identity' => ['Identity number to send', false, 'iyzico insists on one for every buyer. Ask them which one to send for customers who never told you theirs.']];

    public const array MONEYS = ['TRY', 'USD', 'EUR', 'GBP'];

    public const array BASE = ['https://api.iyzipay.com', 'https://sandbox-api.iyzipay.com'];

    public const int MINUTES = 30;

    protected function door(): PendingRequest
    {
        return $this->plain();
    }

    /** Every request carries a signature over its address and its exact words. */
    public static function signed(string $key, string $secret, string $mix, string $path, string $words): string
    {
        return 'IYZWSv2 '.base64_encode("apiKey:$key&randomKey:$mix&signature:".hash_hmac('sha256', $mix.$path.$words, $secret));
    }

    private function say(string $path, array $with): array
    {
        $words = json_encode($with, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $mix = Str::random(16);
        $door = $this->plain()->withHeaders(['Authorization' => self::signed($this->on('key'), $this->on('secret'), $mix, $path, $words), 'x-iyzi-rnd' => $mix])->withBody($words);

        return $this->ask('post', $path, [], $door);
    }

    private static function good(array $is): array
    {
        return ($is['status'] ?? '') === 'success' ? $is : throw new Refused('iyzico said: '.Str::limit((string) ($is['errorMessage'] ?? 'no'), 200));
    }

    public function make(Payment $one, array $who): array
    {
        $name = trim($who['first'].' '.$who['last']);
        $place = ['contactName' => $name, 'city' => $who['city'] ?: '-', 'country' => $who['country'] ?: '-', 'address' => $who['address'] ?: '-'];
        $sum = number_format($one->amount, 2, '.', '');
        $is = self::good($this->say('/payment/iyzipos/checkoutform/initialize/auth/ecom', ['locale' => app()->getLocale() === 'tr' ? 'tr' : 'en', 'conversationId' => $one->ours, 'price' => $sum, 'paidPrice' => $sum, 'currency' => $one->currency, 'basketId' => $one->ours, 'paymentGroup' => 'PRODUCT', 'callbackUrl' => Till::home($one),
            'buyer' => ['id' => 'u'.$who['user'], 'name' => $who['first'], 'surname' => $who['last'], 'identityNumber' => $this->on('identity'), 'email' => $who['mail'], 'registrationAddress' => $place['address'], 'city' => $place['city'], 'country' => $place['country'], 'ip' => (string) request()->ip()] + array_filter(['gsmNumber' => $who['phone']]),
            'billingAddress' => $place, 'basketItems' => [['id' => $one->ours, 'name' => $who['title'], 'category1' => 'Hosting', 'itemType' => 'VIRTUAL', 'price' => $sum]]]));

        return [self::id($is['token'] ?? null), self::link($is['paymentPageUrl'] ?? null)];
    }

    public function look(Payment $one): array
    {
        $is = $this->say('/payment/iyzipos/checkoutform/auth/ecom/detail', ['locale' => 'en', 'conversationId' => $one->ours, 'token' => $one->theirs]);
        if (($is['paymentStatus'] ?? '') === 'SUCCESS') {
            // Fraud: 1 is fine, 0 is still being looked at, -1 is refused.
            return match ((int) ($is['fraudStatus'] ?? 0)) {
                1 => ['paid', is_numeric($is['price'] ?? null) ? (float) $is['price'] : null, $is['currency'] ?? null, ['payment' => (string) data_get($is, 'itemTransactions.0.paymentTransactionId')]],
                -1 => ['failed'],
                default => ['busy'],
            };
        }

        return ['open'];
    }

    public function back(Payment $one, float $amount): void
    {
        self::good($this->say('/payment/refund', ['locale' => 'en', 'conversationId' => $one->ours, 'paymentTransactionId' => $one->extra['payment'] ?? '', 'price' => number_format($amount, 2, '.', ''), 'currency' => $one->currency, 'ip' => (string) request()->ip()]));
    }

    public function test(): void
    {
        // Their own test address takes any key, so something is asked for that needs one.
        $is = $this->say('/payment/iyzipos/checkoutform/auth/ecom/detail', ['locale' => 'en', 'conversationId' => 'bxtest', 'token' => 'bxtest']);
        if (in_array((string) ($is['errorCode'] ?? ''), ['1000', '1001', '1002'], true)) {
            self::good($is);
        }
    }
}
