<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Refused;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

/** Their payment links. What became of one is known only from their message, and that is why its signature is checked here. */
class Paytr extends Way
{
    public const string NAME = 'PayTR';

    public const string HELP = 'PayTR, Information: number, key and salt of the shop. The Link API has to be turned on for your account. Your shop must be reached from the internet, since PayTR tells it of the payment.';

    public const array FIELDS = ['id' => ['Merchant ID', false, ''], 'key' => ['Merchant key', true, ''], 'salt' => ['Merchant salt', true, '']];

    public const array MONEYS = ['TRY', 'USD', 'EUR', 'GBP', 'RUB'];

    public const array BASE = ['https://www.paytr.com/odeme', 'https://www.paytr.com/odeme'];

    protected function door(): PendingRequest
    {
        return $this->plain()->asForm();
    }

    private function signed(string $words): string
    {
        return base64_encode(hash_hmac('sha256', $words, $this->on('key'), true));
    }

    private static function good(array $is): array
    {
        return ($is['status'] ?? '') === 'success' ? $is : throw new Refused('PayTR said: '.Str::limit((string) ($is['err_msg'] ?? $is['reason'] ?? 'no'), 200));
    }

    public function make(Payment $one, array $who): array
    {
        $name = Str::limit($who['title'], 190, '');
        $name = mb_strlen($name) < 4 ? "Bill $name" : $name;
        [$price, $money, $lang] = [(string) self::small($one->amount, $one->currency), $one->currency === 'TRY' ? 'TL' : $one->currency, app()->getLocale() === 'tr' ? 'tr' : 'en'];
        $is = self::good($this->ask('post', '/api/link/create', ['merchant_id' => $this->on('id'), 'name' => $name, 'price' => $price, 'currency' => $money, 'max_installment' => '1', 'link_type' => 'product', 'lang' => $lang, 'min_count' => '1', 'max_count' => '1', 'expiry_date' => $one->until->clone()->timezone('Europe/Istanbul')->format('Y-m-d H:i:s'), 'callback_link' => Till::told($one), 'callback_id' => $one->ours, 'debug_on' => '0', 'paytr_token' => $this->signed($name.$price.$money.'1'.'product'.$lang.'1'.$this->on('salt'))]));

        return [self::id($is['id'] ?? null), self::link($is['link'] ?? null)];
    }

    public function heard(Payment $one, Request $request): void
    {
        $said = fn (string $key): string => is_scalar($request->input($key)) ? (string) $request->input($key) : '';
        if ($said('callback_id') !== $one->ours || $said('hash') === '' || ! hash_equals($this->signed($one->ours.$said('merchant_oid').$this->on('salt').$said('status').$said('total_amount')), $said('hash'))) {
            return;
        }
        if ($said('status') === 'success') {
            $one->extra = array_merge((array) $one->extra, ['payment' => self::id($said('merchant_oid'))]);
        }
    }

    public function look(Payment $one): array
    {
        $order = $one->extra['payment'] ?? null;
        if (! $order) {
            return ['open'];
        }
        $is = self::good($this->ask('post', '/durum-sorgu', ['merchant_id' => $this->on('id'), 'merchant_oid' => $order, 'paytr_token' => $this->signed($this->on('id').$order.$this->on('salt'))]));
        $money = strtoupper((string) ($is['currency'] ?? ''));

        return ['paid', is_numeric($is['payment_amount'] ?? null) ? (float) $is['payment_amount'] : null, $money === 'TL' ? 'TRY' : $money];
    }

    public function back(Payment $one, float $amount): void
    {
        [$order, $sum] = [$one->extra['payment'] ?? '', number_format($amount, 2, '.', '')];
        self::good($this->ask('post', '/iade', ['merchant_id' => $this->on('id'), 'merchant_oid' => $order, 'return_amount' => $sum, 'paytr_token' => $this->signed($this->on('id').$order.$sum.$this->on('salt'))]));
    }

    public function test(): void
    {
        $order = 'bxtest'.Str::lower(Str::random(8));
        $is = $this->ask('post', '/durum-sorgu', ['merchant_id' => $this->on('id'), 'merchant_oid' => $order, 'paytr_token' => $this->signed($this->on('id').$order.$this->on('salt'))]);
        // An order that is not there is the right answer. Everything about the token or the shop is a wrong key.
        if (preg_match('/token|merchant_id|hash|yetki|ma[gğ]aza/iu', (string) ($is['err_msg'] ?? '')) === 1) {
            self::good($is);
        }
    }
}
