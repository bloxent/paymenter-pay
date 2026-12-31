<?php
// Asks every provider at its real address with keys that are wrong on purpose. Right is: it refuses the key, in words. Nothing is bought or sent.
// php hosts.php [only,these]
chdir('/app'); require 'vendor/autoload.php'; $app = require 'bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Paymenter\Extensions\Gateways\BloxentPay\{Refused, Till};
$only = array_filter(explode(',', $argv[1] ?? '')); $strange = 0;
foreach (Till::WAYS as $id => $kind) {
    if ($only && ! in_array($id, $only, true)) { continue; }
    foreach ($kind::BASE[0] === $kind::BASE[1] ? [0] : [0, 1] as $test) {
        $set = ['way' => $id, 'test' => $test]; foreach ($kind::FIELDS as $key => $_) { $set[$key] = $key === 'region' ? 'egypt' : 'bxwrong000000000000000000'; }
        try { (new $kind($set))->test(); $said = 'TOOK THE WRONG KEY'; $strange++; } catch (Refused $e) { $said = $e->getCode().' '.$e->getMessage(); if (! in_array($e->getCode(), [400, 401, 403], true) && ! preg_match('/api key|credentials|magaza/i', $e->getMessage())) { $strange++; $said = "LOOK  $said"; } }
        printf("%-13s %-5s %s\n", $id, $test ? 'test' : 'live', mb_substr($said, 0, 150));
    }
}
echo $strange, " to look at\n";
