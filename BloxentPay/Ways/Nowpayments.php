<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Nowpayments extends Way
{
    public const string NAME = 'NOWPayments';

    public const string HELP = 'NOWPayments, Settings, Payments: an API key, and an IPN secret has to exist there. The sandbox is an account of its own. Your shop must be reached from the internet, since they tell it which payment belongs to the bill.';

    public const array FIELDS = ['key' => ['API key', true, '']];

    public const array BASE = ['https://api.nowpayments.io/v1', 'https://api-sandbox.nowpayments.io/v1'];

    public const bool REFUNDS = false;

    public const int MINUTES = 1440;

    protected function door(): PendingRequest
    {
        return $this->plain()->withHeaders(['x-api-key' => $this->on('key')]);
    }

    public function make(Payment $one, array $who): array
    {
        $is = $this->ask('post', '/invoice', ['price_amount' => $one->amount, 'price_currency' => strtolower($one->currency), 'order_id' => $one->ours, 'order_description' => $who['title'], 'ipn_callback_url' => Till::told($one), 'success_url' => Till::home($one), 'cancel_url' => Till::home($one)]);

        return [self::id($is['id'] ?? null), self::link($is['invoice_url'] ?? null)];
    }

    /** Only the number is taken from the message. Whose it is and what it is worth, they are asked. */
    public function heard(Payment $one, Request $request): void
    {
        $number = $request->input('payment_id') ?? $request->input('NP_id');
        if (is_scalar($number) && preg_match('/^\d{4,20}$/D', (string) $number) === 1) {
            $one->extra = array_merge((array) $one->extra, ['payment' => (string) $number]);
        }
    }

    public function look(Payment $one): array
    {
        $number = $one->extra['payment'] ?? null;
        if (! $number) {
            return ['open'];
        }
        $is = $this->ask('get', '/payment/'.$number);
        if (($is['order_id'] ?? null) !== $one->ours) {
            return ['open', null, null, ['payment' => null]];
        }

        return match ($is['payment_status'] ?? '') {
            'finished' => ['paid', is_numeric($is['price_amount'] ?? null) ? (float) $is['price_amount'] : null, $is['price_currency'] ?? null],
            'confirming', 'confirmed', 'sending' => ['busy'],
            'partially_paid' => (float) ($is['pay_amount'] ?? 0) > 0 ? ['paid', floor((float) $is['price_amount'] * (float) ($is['actually_paid'] ?? 0) / (float) $is['pay_amount'] * 100) / 100, $is['price_currency'] ?? null] : ['busy'],
            // On their page the customer may choose another coin and begin again.
            default => ['open'],
        };
    }

    public function test(): void
    {
        $this->ask('get', '/merchant/coins');
    }
}
