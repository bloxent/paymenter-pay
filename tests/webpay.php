<?php
// A real payment page at Transbank, in their public integration environment. Commerce code and key are the ones Transbank prints for everybody in its own package; they are read from there, not kept here.
chdir('/app'); require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Ways\Webpay;
$raw = fn (string $f): string => Http::timeout(20)->get("https://raw.githubusercontent.com/TransbankDevelopers/transbank-sdk-php/master/src/$f")->throw()->body();
preg_match("/INTEGRATION_API_KEY\s*=\s*'(\w+)'/", $raw('Webpay/Options.php').$raw('Webpay/WebpayPlus.php'), $k); preg_match("/INTEGRATION_COMMERCE_CODE\s*=\s*'(\d+)'/", $raw('Webpay/WebpayPlus.php'), $c);
if (! $k || ! $c) { exit("the public keys were not found\n"); }
$way = new Webpay(['key' => $c[1], 'secret' => $k[1], 'test' => '1']); $way->test(); echo "keys taken\n";
$one = new Payment(['ours' => 'bx1x'.Illuminate\Support\Str::lower(Illuminate\Support\Str::random(14)), 'amount' => 9990, 'currency' => 'CLP']); $one->created_at = now();
[$token, $link] = $way->make($one, []); $one->theirs = $token; echo 'page: ', strtok($link, '?'), "\nstate: ", $way->look($one)[0], "\n";
$page = Http::timeout(20)->get($link); echo 'the page answers ', $page->status(), ', ', strlen($page->body()), " letters, ", str_contains($page->body(), 'Webpay') || str_contains($page->effectiveUri(), 'webpay') ? 'Webpay' : 'something else', "\n";
$one->extra = ['came' => true]; echo 'yes to a payment that nobody made: ', $way->look($one)[0], "\n";
