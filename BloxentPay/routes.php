<?php

use App\Models\Gateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Refused;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Ways\Paddle;

// Asks for one payment at most twenty times a minute, whoever knocks.
$ask = function (Payment $one, Request $request): bool {
    if (! RateLimiter::attempt("bxpay-ask-$one->id", 20, fn (): bool => true)) {
        return false;
    }
    try {
        Till::settle($one, $request);
    } catch (Refused $e) {
        $one->newQuery()->whereKey($one->id)->update(['wrong' => mb_substr($e->getMessage(), 0, 280)]);

        return false;
    }

    return true;
};

Route::middleware('throttle:bxpay')->prefix('/extensions/pay')->group(function () use ($ask): void {
    // The customer comes back. Some providers send them with a form from another site, and then nobody is signed in on this request. The bill itself asks for that.
    Route::match(['get', 'post'], '/back/{ours}', function (Request $request, string $ours) use ($ask) {
        $one = Payment::where('ours', $ours)->firstOrFail();
        $ask($one, $request);

        return redirect()->to(route('invoices.show', $one->invoice).'?checkPayment=true', 303);
    })->name('bxpay.back');

    // The provider says that something happened. It is only a reason to ask it.
    Route::match(['get', 'post'], '/told/{ours}', function (Request $request, string $ours) use ($ask) {
        $one = Payment::where('ours', $ours)->firstOrFail();
        $good = $ask($one, $request);
        $thanks = $one->gateway ? rescue(fn (): string => Till::way($one->gateway)->thanks(), 'OK', false) : 'OK';

        return $good ? response($thanks, 200, ['Content-Type' => $thanks[0] === '{' ? 'application/json' : 'text/plain']) : response('later', 503);
    })->name('bxpay.heard');

    // The same for those who know only one address for the whole shop.
    Route::post('/heard/{gateway}', function (Request $request, int $gateway) use ($ask) {
        $row = Gateway::where('extension', 'BloxentPay')->find($gateway) ?? abort(404);
        $one = Till::find($row, $request);

        // One that is not ours, or of another program with the same account, is no mistake.
        return $one === null || $ask($one, $request) ? response('OK', 200, ['Content-Type' => 'text/plain']) : response('later', 503);
    })->whereNumber('gateway')->name('bxpay.all');

    // Paddle has no page of its own: it opens on one of the shop.
    Route::get('/page/{ours}', function (string $ours) {
        $one = Payment::where(['ours' => $ours, 'way' => 'paddle'])->firstOrFail();
        $way = $one->gateway ? Till::way($one->gateway) : abort(404);
        abort_unless($way instanceof Paddle, 404);
        [$token, $test] = $way->page();

        return response()->view('bxpay::paddle', ['one' => $one, 'token' => $token, 'test' => $test, 'home' => Till::home($one)]);
    })->name('bxpay.page');
});
