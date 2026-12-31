<?php

namespace Paymenter\Extensions\Gateways\BloxentPay;

use App\Enums\InvoiceTransactionStatus;
use App\Exceptions\DisplayException;
use App\Helpers\ExtensionHelper;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Throwable;

/** Bills of the shop and payments at a provider. What counts is only what the provider answers when it is asked, never what somebody sends us. */
final class Till
{
    public const array WAYS = ['revolut' => Ways\Revolut::class, 'gocardless' => Ways\Gocardless::class, 'square' => Ways\Square::class, 'paddle' => Ways\Paddle::class, 'polar' => Ways\Polar::class,
        'razorpay' => Ways\Razorpay::class, 'cashfree' => Ways\Cashfree::class, 'tap' => Ways\Tap::class, 'paymob' => Ways\Paymob::class, 'paystack' => Ways\Paystack::class,
        'iyzico' => Ways\Iyzico::class, 'paytr' => Ways\Paytr::class, 'mercadopago' => Ways\Mercadopago::class, 'webpay' => Ways\Webpay::class,
        'midtrans' => Ways\Midtrans::class, 'tripay' => Ways\Tripay::class, 'duitku' => Ways\Duitku::class, 'xendit' => Ways\Xendit::class, 'hitpay' => Ways\Hitpay::class, 'paymongo' => Ways\Paymongo::class,
        'coingate' => Ways\Coingate::class, 'nowpayments' => Ways\Nowpayments::class];

    public static function way(Gateway $row): Way
    {
        $set = $row->settings()->get()->pluck('value', 'key')->all();
        $kind = self::WAYS[$set['way'] ?? ''] ?? throw new Refused('No provider is chosen for this entry.');

        return new $kind($set);
    }

    /** @return string where to pay */
    public static function open(Invoice $bill, float $total, Gateway $row): string
    {
        // Two presses at once must not make two of them.
        return Cache::lock("bxpay-bill-$bill->id", 60)->block(30, function () use ($bill, $total, $row): string {
            $sum = number_format($total, 2, '.', '');
            $old = Payment::where(['invoice_id' => $bill->id, 'gateway_id' => $row->id, 'state' => 'open', 'currency' => $bill->currency_code])->whereNotNull('link')->where('until', '>', now()->addMinutes(5))->latest('id')->first();
            if ($old && $old->money() === $sum) {
                return $old->link;
            }
            $one = null;
            try {
                $way = self::way($row);
                $one = Payment::create(['invoice_id' => $bill->id, 'gateway_id' => $row->id, 'way' => array_search($way::class, self::WAYS, true), 'ours' => "bx{$bill->id}x".Str::lower(Str::random(14)), 'amount' => $sum, 'currency' => $bill->currency_code, 'until' => now()->addMinutes($way::MINUTES)]);
                [$theirs, $link, $extra] = $way->make($one, self::who($bill)) + [2 => []];
                $one->update(['theirs' => $theirs, 'link' => $link, 'extra' => $extra]);
            } catch (Refused $e) {
                report($e);
                $one?->update(['state' => 'failed', 'wrong' => Str::limit($e->getMessage(), 280)]);
                throw new DisplayException(__('bxpay::t.silent'));
            }

            return $link;
        });
    }

    /** What some providers insist on. Nothing that they do not ask for. */
    private static function who(Invoice $bill): array
    {
        $user = $bill->user;
        $more = $user->properties()->pluck('value', 'key');
        $phone = preg_replace('/[^0-9+]/', '', (string) $more->get('phone'));

        return ['title' => __('bxpay::t.bill', ['number' => $bill->number ?: $bill->id]), 'first' => (string) ($user->first_name ?: 'Customer'), 'last' => (string) ($user->last_name ?: '-'), 'mail' => $user->email, 'phone' => $phone,
            'address' => (string) $more->get('address'), 'city' => (string) $more->get('city'), 'zip' => (string) $more->get('zip'), 'state' => (string) $more->get('state'), 'country' => strtoupper((string) $more->get('country')), 'user' => (int) $user->id];
    }

    public static function home(Payment $one): string
    {
        return route('bxpay.back', ['ours' => $one->ours]);
    }

    public static function told(Payment $one): string
    {
        return route('bxpay.heard', ['ours' => $one->ours]);
    }

    /** Asks the provider how it stands and writes it down. As often as you like: it counts once. */
    public static function settle(Payment $one, ?Request $request = null): Payment
    {
        // No transaction around it: a paid bill sets off orders and letters, and those must find it written down.
        return self::alone($one, function (Payment $one) use ($request): Payment {
            if ($one->booked_at !== null || $one->gateway === null) {
                return $one;
            }
            $way = self::way($one->gateway);
            if ($request) {
                $way->heard($one, $request);
                // Kept even when the provider does not answer now.
                $one->isDirty() && $one->save();
            }
            [$state, $paid, $money, $more] = $way->look($one) + [1 => null, 2 => null, 3 => []];
            $one->forceFill(['state' => $state, 'paid' => $paid ?? $one->paid, 'extra' => array_merge((array) $one->extra, $more), 'looked_at' => now(), 'wrong' => null]);
            if ($state === 'paid') {
                if (! is_numeric($paid) || strtoupper((string) $money) !== strtoupper($one->currency)) {
                    $one->forceFill(['state' => 'other', 'wrong' => 'Paid in another money, or without an amount. Nothing was booked.'])->save();

                    return $one;
                }
                // Less than asked for is written down as what it is. More, like a fee for instalments, does not change the bill.
                self::book($one, min($paid, $one->amount));
            } elseif ($state === 'busy') {
                self::note($one, InvoiceTransactionStatus::Processing, $one->amount);
            } elseif ($state === 'failed') {
                InvoiceTransaction::where(['transaction_id' => $one->ours, 'invoice_id' => $one->invoice_id, 'status' => InvoiceTransactionStatus::Processing])->get()->each->update(['status' => InvoiceTransactionStatus::Failed]);
            }
            $one->save();

            return $one;
        });
    }

    /** One after the other. Stopped half-way it is simply done again: a payment has one number, and Paymenter counts that once. */
    private static function alone(Payment $one, callable $do): mixed
    {
        return Cache::lock("bxpay-$one->id", 90)->block(40, fn (): mixed => $do(Payment::findOrFail($one->id)));
    }

    private static function note(Payment $one, InvoiceTransactionStatus $status, float $amount): void
    {
        $is = ExtensionHelper::addPayment($one->invoice_id, 'BloxentPay', $amount, transactionId: $one->ours, status: $status);
        // Paymenter takes the first entry of this kind. There are several.
        (int) $is->gateway_id === (int) $one->gateway_id || $is->update(['gateway_id' => $one->gateway_id]);
    }

    private static function book(Payment $one, float $amount): void
    {
        self::note($one, InvoiceTransactionStatus::Succeeded, $amount);
        $one->booked_at = now();
    }

    public static function back(InvoiceTransaction $transaction, float $amount): bool
    {
        $one = Payment::where(['ours' => $transaction->transaction_id, 'invoice_id' => $transaction->invoice_id])->first() ?? throw new Refused('This payment is not known here.');

        return self::alone($one, function (Payment $one) use ($amount): bool {
            $before = (float) ($one->extra['back'] ?? 0);
            if ($amount <= 0 || $before + $amount > $one->paid + 0.001) {
                throw new Refused('More than was paid cannot go back.');
            }
            self::way($one->gateway)->back($one, round($amount, 2));
            $one->update(['extra' => array_merge((array) $one->fresh()->extra, ['back' => round($before + $amount, 2)])]);

            return true;
        });
    }

    /** Looks for a payment of ours in whatever was sent. It is only a reason to ask. */
    public static function find(Gateway $row, Request $request): ?Payment
    {
        $all = [];
        $data = strlen($request->getContent()) < 200000 ? $request->all() : [];
        array_walk_recursive($data, function (mixed $one) use (&$all): void {
            is_scalar($one) && strlen((string) $one) > 3 && strlen((string) $one) < 192 && count($all) < 400 && $all[(string) $one] = true;
        });
        $all = array_map('strval', array_keys($all));

        return $all === [] ? null : Payment::where('gateway_id', $row->id)->where(fn ($q) => $q->whereIn('ours', $all)->orWhereIn('theirs', $all))->latest('id')->first();
    }

    /** Every minute. What just began is looked at each time, what is older less often, and after a few days no more. */
    public static function look(): void
    {
        Payment::query()->whereNull('booked_at')->whereIn('gateway_id', Gateway::where('extension', 'BloxentPay')->select('id'))->whereNotNull('theirs')->whereIn('state', ['open', 'busy'])->where('created_at', '>', now()->subDays(10))
            ->where(fn ($q) => $q->whereNull('looked_at')
                ->orWhere(fn ($q) => $q->where('created_at', '>', now()->subHours(2))->where('looked_at', '<', now()->subSeconds(50)))
                ->orWhere(fn ($q) => $q->where('created_at', '>', now()->subDays(2))->where('looked_at', '<', now()->subMinutes(20)))
                ->orWhere('looked_at', '<', now()->subHours(6)))
            ->orderBy('looked_at')->limit(60)->get()->groupBy('gateway_id')->each(function ($some): void {
                $wrong = 0;
                foreach ($some as $one) {
                    try {
                        self::settle($one);
                    } catch (Throwable $e) {
                        $e instanceof Refused || report($e);
                        $one->newQuery()->whereKey($one->id)->update(['looked_at' => now(), 'wrong' => Str::limit($e->getMessage(), 280)]);
                        // A provider that does not answer is not asked sixty times.
                        if (++$wrong > 2) {
                            break;
                        }
                    }
                }
            });
    }
}
