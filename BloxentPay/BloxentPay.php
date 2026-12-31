<?php

namespace Paymenter\Extensions\Gateways\BloxentPay;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Gateway;
use App\Helpers\ExtensionHelper;
use App\Models\Gateway as Row;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\View;
use Illuminate\Support\HtmlString;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;

#[ExtensionMeta(
    name: 'Pay',
    description: 'Twenty-two payment providers in one extension, from Revolut and GoCardless to Razorpay, Mercado Pago and Midtrans. Every key is tried before the first customer sees it.',
    version: '1.0.0',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-pay',
    icon: 'ri-bank-card-line',
)]
class BloxentPay extends Gateway
{
    private const string PATH = 'extensions/Gateways/BloxentPay/database/migrations';

    /** The entries are made under Administration, Pay: one for every provider, with its own fields. */
    public function getConfig($values = []): array
    {
        return [['name' => 'about', 'type' => 'placeholder', 'label' => new HtmlString('Save this, then choose your providers under Administration, Pay. This entry itself is not shown to customers.')]];
    }

    public function boot(): void
    {
        Lang::addNamespace('bxpay', __DIR__.'/lang');
        View::addNamespace('bxpay', __DIR__.'/resources/views');
        RateLimiter::for('bxpay', fn (Request $request): Limit => Limit::perMinute(120)->by('bxpay|'.$request->ip()));
        require __DIR__.'/routes.php';
        Event::listen('permissions', fn (): array => ['admin.bxpay.view' => 'View payments of Pay', 'admin.bxpay.update' => 'Set up providers of Pay']);
        if (app()->runningInConsole()) {
            Schedule::call(fn () => Till::look())->name('bxpay-look')->everyMinute()->withoutOverlapping(10)->onOneServer();
        }
        Event::listen('bxguard.data', fn (User $user): array => ['pay' => Payment::whereHas('invoice', fn ($bill) => $bill->where('user_id', $user->id))->get()->map(fn (Payment $one): array => ['day' => $one->created_at?->toDateString(), 'provider' => $one->way, 'amount' => $one->amount, 'currency' => $one->currency, 'state' => $one->state])->all()]);
    }

    public function canUseGateway($total, $currency, $type, $items = []): bool
    {
        $kind = Till::WAYS[$this->config('way') ?? ''] ?? null;
        // Nobody is sent to a provider whose keys were never right.
        if ($kind === null || ! $this->config('on') || $this->config('tested') !== 'good' || $total <= 0) {
            return false;
        }
        $currency = strtoupper((string) $currency);
        $moneys = self::codes($this->config('moneys'));
        $lands = self::codes($this->config('lands'));
        $most = (float) $this->config('most');
        $home = strtoupper((string) auth()->user()?->properties()->where('key', 'country')->value('value'));

        return ($kind::MONEYS === [] || in_array($currency, $kind::MONEYS, true)) && ($moneys === [] || in_array($currency, $moneys, true))
            && $total >= (float) $this->config('least') && ($most <= 0 || $total <= $most)
            && ($lands === [] || $home === '' || in_array($home, $lands, true));
    }

    /** @return list<string> */
    private static function codes(mixed $words): array
    {
        return array_values(array_filter(preg_split('/[^A-Z]+/', strtoupper((string) $words))));
    }

    public function pay(Invoice $invoice, $total): string
    {
        return Till::open($invoice, (float) $total, Row::where('extension', 'BloxentPay')->findOrFail((int) $this->config('row')));
    }

    public function supportsRefunds(): bool
    {
        $kind = Till::WAYS[$this->config('way') ?? ''] ?? null;

        return $kind !== null && $kind::REFUNDS;
    }

    public function refund(InvoiceTransaction $transaction, $amount): bool
    {
        return Till::back($transaction, (float) $amount);
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    /** Saved in the admin area. The table is made here too, for whoever adds it as a gateway by hand. */
    public function enabled($row = null): void
    {
        $this->installed();
    }

    public function upgraded($old = null): void
    {
        $this->installed();
    }

    public function uninstalled(): void
    {
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}
