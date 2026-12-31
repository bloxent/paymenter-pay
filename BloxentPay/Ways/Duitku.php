<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Ways;

use Illuminate\Http\Client\PendingRequest;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Refused;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Way;

class Duitku extends Way
{
    public const string NAME = 'Duitku';

    public const string HELP = 'Duitku, My project: merchant code and API key. The sandbox has a project of its own.';

    public const array FIELDS = ['code' => ['Merchant code', false, ''], 'key' => ['API key', true, '']];

    public const array MONEYS = ['IDR'];

    public const array BASE = ['https://api-prod.duitku.com/api/merchant', 'https://api-sandbox.duitku.com/api/merchant'];

    public const bool REFUNDS = false;

    public const int MINUTES = 1440;

    protected function door(): PendingRequest
    {
        $now = (string) now()->getTimestampMs();

        return $this->plain()->withHeaders(['x-duitku-signature' => hash('sha256', $this->on('code').$now.$this->on('key')), 'x-duitku-timestamp' => $now, 'x-duitku-merchantcode' => $this->on('code')]);
    }

    public function make(Payment $one, array $who): array
    {
        $is = $this->ask('post', '/createInvoice', ['paymentAmount' => self::whole($one), 'merchantOrderId' => $one->ours, 'productDetails' => $who['title'], 'customerVaName' => trim($who['first'].' '.$who['last']), 'email' => $who['mail'], 'phoneNumber' => $who['phone'], 'callbackUrl' => Till::told($one), 'returnUrl' => Till::home($one), 'expiryPeriod' => static::MINUTES]);

        return [self::id($is['reference'] ?? null), self::link($is['paymentUrl'] ?? null)];
    }

    private function state(string $order): array
    {
        return $this->ask('post', '/transactionStatus', ['merchantCode' => $this->on('code'), 'merchantOrderId' => $order, 'signature' => md5($this->on('code').$order.$this->on('key'))]);
    }

    public function look(Payment $one): array
    {
        try {
            $is = $this->state($one->ours);
        } catch (Refused $e) {
            // Unknown there until the customer has chosen how to pay.
            return $e->getCode() === 404 ? ['open'] : throw $e;
        }

        return match ((string) ($is['statusCode'] ?? '')) {
            '00' => ['paid', is_numeric($is['amount'] ?? null) ? (float) $is['amount'] : null, 'IDR'],
            '02' => ['failed'],
            default => ['open'],
        };
    }

    public function test(): void
    {
        try {
            // An invoice with nothing in it. Who they are is looked at first, so the complaint says whether the keys are right.
            $this->ask('post', '/createInvoice', ['paymentAmount' => 0]);
        } catch (Refused $e) {
            if ($e->getCode() !== 400 || preg_match('/merchant not found|signature|unauthori|api ?key/i', $e->getMessage()) === 1) {
                throw $e;
            }
        }
    }
}
