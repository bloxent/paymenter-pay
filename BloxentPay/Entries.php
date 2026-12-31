<?php

namespace Paymenter\Extensions\Gateways\BloxentPay;

use App\Models\Gateway;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/** The entries of the owner: one gateway of Paymenter for every provider. */
final class Entries
{
    public const array GROUPS = [
        'Many countries' => ['revolut', 'square', 'paddle', 'polar', 'gocardless'],
        'India' => ['razorpay', 'cashfree'],
        'Middle East and Africa' => ['tap', 'paymob', 'paystack'],
        'Turkey' => ['iyzico', 'paytr'],
        'Latin America' => ['mercadopago', 'webpay'],
        'South East Asia' => ['midtrans', 'tripay', 'duitku', 'xendit', 'hitpay', 'paymongo'],
        'Cryptocurrency' => ['coingate', 'nowpayments'],
    ];

    /** Said in one line, so nobody has to look them up. */
    public const array ABOUT = [
        'revolut' => 'Cards, Revolut Pay, Apple Pay and Google Pay', 'square' => 'Cards and wallets, for shops with a Square account', 'paddle' => 'Sells in its own name and pays the sales tax of every country', 'polar' => 'Sells in its own name and pays the sales tax of every country', 'gocardless' => 'From bank to bank, for euros and pounds',
        'razorpay' => 'UPI, cards, netbanking and wallets', 'cashfree' => 'UPI, cards, netbanking and wallets', 'tap' => 'KNET, mada, Benefit, cards and Apple Pay in the Gulf', 'paymob' => 'Cards and mobile wallets in Egypt, Saudi Arabia and the Emirates', 'paystack' => 'Cards, bank transfer, USSD and mobile money',
        'iyzico' => 'Cards of Turkish banks and from abroad', 'paytr' => 'Cards of Turkish banks, with payment links', 'mercadopago' => 'Pix, cards, boleto, OXXO and more, by country', 'webpay' => 'Cards in Chile, over Transbank',
        'midtrans' => 'QRIS, GoPay, bank transfer and cards', 'tripay' => 'QRIS, virtual accounts and wallets', 'duitku' => 'QRIS, virtual accounts, wallets and shops', 'xendit' => 'Bank transfer, wallets, QR and cards', 'hitpay' => 'PayNow, cards, GrabPay and more', 'paymongo' => 'QR Ph, GCash, Maya and cards', 'coingate' => 'Bitcoin, Lightning and many more coins', 'nowpayments' => 'Over a hundred coins',
    ];

    public static function all(): Collection
    {
        return Gateway::where('extension', 'BloxentPay')->with('settings')->orderBy('name')->get()->filter(fn (Gateway $row): bool => isset(Till::WAYS[self::of($row, 'way') ?? '']))->values();
    }

    public static function of(Gateway $row, string $key): mixed
    {
        return $row->settings->firstWhere('key', $key)?->value;
    }

    /** A secret that is left empty stays what it was. */
    public static function save(?Gateway $row, string $way, string $name, array $set): Gateway
    {
        $kind = Till::WAYS[$way] ?? throw new Refused('This provider is not known.');
        $name = trim($name);
        if ($name === '' || Gateway::where('name', $name)->when($row, fn ($q) => $q->whereKeyNot($row->id))->exists()) {
            throw new Refused('Another entry has this name already.');
        }
        if ($row === null) {
            $row = Gateway::create(['name' => $name, 'extension' => 'BloxentPay', 'type' => 'gateway', 'enabled' => true]);
            self::put($row, ['way' => $way, 'row' => (string) $row->id, 'on' => '1']);
        } else {
            $row->update(['name' => $name]);
        }
        foreach ($kind::FIELDS as $key => [, $secret]) {
            $word = trim((string) ($set[$key] ?? ''));
            if (! $secret || $word !== '') {
                self::put($row, [$key => $word], $secret);
            }
        }
        self::put($row, ['test' => ($set['test'] ?? false) && $kind::BASE[0] !== $kind::BASE[1] ? '1' : '', 'moneys' => strtoupper((string) ($set['moneys'] ?? '')), 'lands' => strtoupper((string) ($set['lands'] ?? '')), 'least' => (string) ($set['least'] ?? ''), 'most' => (string) ($set['most'] ?? '')]);

        return $row->load('settings');
    }

    public static function put(Gateway $row, array $set, bool $secret = false): void
    {
        foreach ($set as $key => $value) {
            $row->settings()->updateOrCreate(['key' => $key], ['value' => $value, 'type' => 'string', 'encrypted' => $secret]);
        }
    }

    /** @return string good, or what is wrong */
    public static function test(Gateway $row): string
    {
        $row->load('settings');
        try {
            $way = Till::way($row);
            foreach ($way::FIELDS as $key => [$label, , $help]) {
                if ($help === '' && trim((string) self::of($row, $key)) === '') {
                    throw new Refused("$label is missing.");
                }
            }
            $way->test();
            $said = 'good';
        } catch (Refused $e) {
            $said = Str::limit($e->getMessage(), 240);
        } catch (Throwable $e) {
            report($e);
            $said = 'Something went wrong here. The log of the shop says what.';
        }
        self::put($row, ['tested' => $said, 'tested_at' => now()->toDateTimeString()]);
        $row->load('settings');

        return $said;
    }
}
