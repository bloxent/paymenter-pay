<?php
// live.php on | state | back <amount> | off: a whole payment in the public test environment of Transbank, with this shop. The keys are the ones Transbank prints for everybody. Everything made here is removed by "off".
chdir('/app'); require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Helpers\ExtensionHelper; use App\Models\{Currency, Gateway, Invoice, InvoiceItem, InvoiceTransaction, User}; use Illuminate\Support\Facades\Http; use Paymenter\Extensions\Gateways\BloxentPay\Entries; use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
$f = '/tmp/pay-live.json'; $m = json_decode(@file_get_contents($f) ?: '[]', true); $do = $argv[1] ?? 'state';
if ($do === 'on') {
    $raw = fn (string $p): string => Http::timeout(20)->get("https://raw.githubusercontent.com/TransbankDevelopers/transbank-sdk-php/master/src/$p")->throw()->body(); $all = $raw('Webpay/Options.php').$raw('Webpay/WebpayPlus.php');
    preg_match("/INTEGRATION_API_KEY\s*=\s*'(\w+)'/", $all, $k); preg_match("/INTEGRATION_COMMERCE_CODE\s*=\s*'(\d+)'/", $all, $c);
    $row = Entries::save(null, 'webpay', 'Webpay try '.bin2hex(random_bytes(2)), ['key' => $c[1], 'secret' => $k[1], 'test' => true]); echo 'keys: ', Entries::test($row), "\n";
    $new = ! Currency::where('code', 'CLP')->exists(); $new && Currency::forceCreate(['code' => 'CLP', 'name' => 'Chilean peso', 'prefix' => '$', 'suffix' => '', 'format' => '1.000,00']);
    $u = User::where('email', $argv[2] ?? 'yara.saleh@example.com')->firstOrFail(); $b = Invoice::create(['user_id' => $u->id, 'currency_code' => 'CLP', 'status' => 'pending', 'due_at' => now()->addWeek()]); InvoiceItem::create(['invoice_id' => $b->id, 'price' => 9990, 'quantity' => 1, 'description' => 'Try of a payment']);
    file_put_contents($f, json_encode(['row' => $row->id, 'bill' => $b->id, 'money' => $new])); $g = ExtensionHelper::getExtension('gateway', 'BloxentPay', $row->load('settings')->settings);
    echo 'offered: ', $g->canUseGateway(9990, 'CLP', 'invoice') ? 'yes' : 'no', "\n", $g->pay($b->fresh(), 9990), "\n"; exit;
}
if ($do === 'back') { $t = InvoiceTransaction::where('invoice_id', $m['bill'])->firstOrFail(); $r = Gateway::with('settings')->find($m['row']); var_dump(ExtensionHelper::getExtension('gateway', 'BloxentPay', $r->settings)->refund($t, (float) $argv[2])); }
if ($do === 'off') { Payment::where('invoice_id', $m['bill'])->delete(); InvoiceTransaction::where('invoice_id', $m['bill'])->delete(); InvoiceItem::where('invoice_id', $m['bill'])->delete(); Invoice::whereKey($m['bill'])->delete(); if ($g = Gateway::withTrashed()->where('extension', 'BloxentPay')->find($m['row'])) { $g->settings()->delete(); $g->forceDelete(); } $m['money'] && Currency::where('code', 'CLP')->delete(); unlink($f); echo "off\n"; exit; }
foreach (Payment::where('invoice_id', $m['bill'])->get() as $p) { echo json_encode([$p->state, $p->paid, $p->wrong, (string) $p->booked_at, $p->extra]), "\n"; } echo 'bill ', Invoice::find($m['bill'])->status, ' ', InvoiceTransaction::where('invoice_id', $m['bill'])->get(['status', 'amount', 'gateway_id'])->toJson(), "\n";
