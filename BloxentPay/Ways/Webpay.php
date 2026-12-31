<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Refused;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

/** Webpay Plus of Transbank. A payment there counts only once the shop has said yes to it, and that has to happen soon after the customer is back. */
class Webpay extends Way
{
    public const string NAME = 'Webpay Plus';

    public const string HELP = 'Transbank gives you a commerce code and an API key secret. For a test, take the ones that Transbank shows to everybody in its documentation for integration.';

    public const array FIELDS = ['key' => ['Commerce code', false, ''], 'secret' => ['API key secret', true, '']];

    public const array MONEYS = ['CLP'];

    public const array BASE = ['https://webpay3g.transbank.cl/rswebpaytransaction/api/webpay/v1.2', 'https://webpay3gint.transbank.cl/rswebpaytransaction/api/webpay/v1.2'];

    public const int MINUTES = 12;

    protected function door(): PendingRequest
    {
        return $this->plain()->withHeaders(['Tbk-Api-Key-Id' => $this->on('key'), 'Tbk-Api-Key-Secret' => $this->on('secret')]);
    }

    public function make(Payment $one, array $who): array
    {
        $is = $this->ask('post', '/transactions', ['buy_order' => substr($one->ours, 0, 26), 'session_id' => $one->ours, 'amount' => self::whole($one), 'return_url' => Till::home($one)]);
        $token = self::id($is['token'] ?? null);

        return [$token, self::link($is['url'] ?? null).'?token_ws='.$token];
    }

    public function heard(Payment $one, Request $request): void
    {
        if ($request->input('token_ws') === $one->theirs) {
            $one->extra = array_merge((array) $one->extra, ['came' => true]);
        } elseif ($request->input('TBK_TOKEN') === $one->theirs) {
            // Turned back on their page. That page is dead now, so the next press needs a new one.
            $one->extra = array_merge((array) $one->extra, ['left' => true]);
        }
    }

    public function look(Payment $one): array
    {
        $is = $this->ask('get', '/transactions/'.$one->theirs);
        if (($is['status'] ?? '') === 'INITIALIZED' && ($one->extra['came'] ?? false)) {
            try {
                $is = $this->ask('put', '/transactions/'.$one->theirs);
            } catch (Refused $e) {
                // Perhaps it went through and only the answer was lost.
                $is = $this->ask('get', '/transactions/'.$one->theirs);
            }
        }

        return match ($is['status'] ?? '') {
            'AUTHORIZED', 'CAPTURED' => (int) ($is['response_code'] ?? -1) === 0 ? ['paid', is_numeric($is['amount'] ?? null) ? (float) $is['amount'] : null, 'CLP'] : ['failed'],
            'FAILED', 'REVERSED', 'NULLIFIED' => ['failed'],
            default => ($one->extra['left'] ?? false) || $one->created_at->lt(now()->subHour()) ? ['failed'] : ['open'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        $this->ask('post', "/transactions/$one->theirs/refunds", ['amount' => (int) round($amount)]);
    }

    public function test(): void
    {
        // A page for paying is the only thing that can be asked for. Nobody opens it, and it ends by itself.
        $this->ask('post', '/transactions', ['buy_order' => 'bxtest'.Str::lower(Str::random(8)), 'session_id' => 'bxtest', 'amount' => 1000, 'return_url' => url('/')]);
    }
}
