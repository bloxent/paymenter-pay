<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="referrer" content="strict-origin-when-cross-origin">
<title>{{ __('bxpay::t.pay') }} {{ config('app.name') }}</title>
<style>
:root { color-scheme: dark; } * { box-sizing: border-box; margin: 0; }
body { min-height: 100dvh; display: grid; place-content: center; justify-items: center; gap: 1.25rem; padding: 2rem 1rem; background: #14161b; color: #f3f4f6; font: 400 1rem/1.6 system-ui, sans-serif; text-align: center; }
h1 { font-size: 1.5rem; line-height: 1.25; } p { color: #b4bac4; max-width: 30rem; } b { color: #f3f4f6; font-size: 1.75rem; font-variant-numeric: tabular-nums; }
.do { display: flex; flex-wrap: wrap; gap: .75rem; justify-content: center; } button, a.key { font: inherit; font-weight: 600; padding: .7rem 1.25rem; border: 0; border-radius: .6rem; background: #f2ab62; color: #1c1408; cursor: pointer; text-decoration: none; } a.key { background: #272b34; color: #f3f4f6; } :focus-visible { outline: 2px solid #f2ab62; outline-offset: 3px; } small a { color: inherit; } small { color: #b4bac4; }
</style>
</head>
<body>
<h1>{{ config('app.name') }}</h1>
<b dir="ltr">{{ number_format($one->amount, 2) }} {{ $one->currency }}</b>
<p id="say" role="status">{{ __('bxpay::t.opens') }}</p>
<div class="do"><button type="button" id="open">{{ __('bxpay::t.pay') }}</button><a class="key" href="{{ $home }}">{{ __('bxpay::t.to_bill') }}</a></div>
<small dir="ltr">Bloxent by <a href="https://zrzur.com" target="_blank" rel="noopener">zrzur.com</a></small>
<script src="https://cdn.paddle.com/paddle/v2/paddle.js"></script>
<script>
(() => {
    const say = document.getElementById('say'), home = @js($home), txn = @js($one->theirs);
    if (! window.Paddle) { say.textContent = @js(__('bxpay::t.blocked')); return }
    @if ($test) Paddle.Environment.set('sandbox'); @endif
    Paddle.Initialize({ token: @js($token), eventCallback: (event) => { if (event.name === 'checkout.completed') location.href = home } });
    const open = () => Paddle.Checkout.open({ transactionId: txn, settings: { displayMode: 'overlay', successUrl: home } });
    document.getElementById('open').addEventListener('click', open);
    // Paddle opens by itself when its number stands in the address.
    if (! new URLSearchParams(location.search).has('_ptxn')) open();
})();
</script>
</body>
</html>
