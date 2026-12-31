<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

/** From bank to bank: Instant Bank Pay. No card, and so nothing that is called back later. */
class Gocardless extends Way
{
    public const string NAME = 'GoCardless';

    public const string HELP = 'GoCardless, Developers, Create, Access token with read and write. For refunds, ask GoCardless to turn them on for your account.';

    public const array FIELDS = ['key' => ['Access token', true, '']];

    public const array MONEYS = ['EUR', 'GBP'];

    public const array BASE = ['https://api.gocardless.com', 'https://api-sandbox.gocardless.com'];

    public const bool TOLD = true;

    protected function door(): PendingRequest
    {
        return $this->plain()->withToken($this->on('key'))->withHeaders(['GoCardless-Version' => '2015-07-06']);
    }

    public function make(Payment $one, array $who): array
    {
        $asked = $this->ask('post', '/billing_requests', ['billing_requests' => ['payment_request' => ['description' => $who['title'], 'amount' => self::small($one->amount, $one->currency), 'currency' => $one->currency], 'metadata' => ['payment' => $one->ours]]]);
        $number = self::id(data_get($asked, 'billing_requests.id'));
        $flow = $this->ask('post', '/billing_request_flows', ['billing_request_flows' => ['redirect_uri' => Till::home($one), 'exit_uri' => Till::home($one), 'links' => ['billing_request' => $number]]]);

        return [$number, self::link(data_get($flow, 'billing_request_flows.authorisation_url'))];
    }

    public function look(Payment $one): array
    {
        $is = data_get($this->ask('get', '/billing_requests/'.$one->theirs), 'billing_requests', []);
        $payment = data_get($is, 'links.payment_request_payment') ?? data_get($is, 'payment_request.links.payment');
        if (! $payment) {
            return match ($is['status'] ?? '') {
                'cancelled' => ['failed'],
                'fulfilling', 'fulfilled' => ['busy'],
                default => ['open'],
            };
        }
        $pay = data_get($this->ask('get', '/payments/'.self::id($payment)), 'payments', []);

        return match ($pay['status'] ?? '') {
            'confirmed', 'paid_out' => ['paid', self::large($pay['amount'] ?? null, $one->currency), $pay['currency'] ?? null, ['payment' => (string) $payment]],
            'failed', 'cancelled', 'customer_approval_denied' => ['failed'],
            default => ['busy'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        // They want to hear the sum of everything that went back, this one included.
        $all = round((float) ($one->extra['back'] ?? 0) + $amount, 2);
        $this->ask('post', '/refunds', ['refunds' => ['amount' => self::small($amount, $one->currency), 'total_amount_confirmation' => self::small($all, $one->currency), 'links' => ['payment' => $one->extra['payment'] ?? '']]]);
    }

    public function test(): void
    {
        $this->ask('get', '/payments', ['limit' => 1]);
    }
}
