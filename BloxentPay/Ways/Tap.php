<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Tap extends Way
{
    public const string NAME = 'Tap';

    public const string HELP = 'Tap, goSell, API credentials: the secret key. It begins with sk_test or sk_live, and that decides.';

    public const array FIELDS = ['key' => ['Secret key', true, '']];

    public const array MONEYS = ['KWD', 'SAR', 'AED', 'BHD', 'QAR', 'OMR', 'EGP', 'JOD', 'USD', 'EUR', 'GBP'];

    public const array BASE = ['https://api.tap.company/v2', 'https://api.tap.company/v2'];

    protected function door(): PendingRequest
    {
        return $this->plain()->withToken($this->on('key'));
    }

    public function make(Payment $one, array $who): array
    {
        $is = $this->ask('post', '/charges', ['amount' => $one->amount, 'currency' => $one->currency, 'description' => $who['title'], 'reference' => ['transaction' => $one->ours, 'order' => $one->ours, 'idempotent' => $one->ours], 'customer' => ['first_name' => $who['first'], 'last_name' => $who['last'], 'email' => $who['mail']], 'source' => ['id' => 'src_all'], 'post' => ['url' => Till::told($one)], 'redirect' => ['url' => Till::home($one)]]);

        return [self::id($is['id'] ?? null), self::link(data_get($is, 'transaction.url'))];
    }

    public function look(Payment $one): array
    {
        $is = $this->ask('get', '/charges/'.$one->theirs);

        return match ($is['status'] ?? '') {
            'CAPTURED' => ['paid', is_numeric($is['amount'] ?? null) ? (float) $is['amount'] : null, $is['currency'] ?? null],
            'AUTHORIZED' => ['busy'],
            'ABANDONED', 'CANCELLED', 'FAILED', 'DECLINED', 'RESTRICTED', 'VOID', 'TIMEDOUT' => ['failed'],
            default => ['open'],
        };
    }

    public function back(Payment $one, float $amount): void
    {
        $this->ask('post', '/refunds', ['charge_id' => $one->theirs, 'amount' => $amount, 'currency' => $one->currency, 'reason' => 'requested_by_customer']);
    }

    public function test(): void
    {
        $this->probe('/charges/chg_TS00000000000000000');
    }
}
