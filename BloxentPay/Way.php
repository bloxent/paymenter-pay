<?php

namespace Paymenter\Extensions\Gateways\BloxentPay;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Throwable;

/** One provider: how a page for paying is made there, how to ask what became of it, and how money goes back. */
abstract class Way
{
    public const string NAME = '';

    /** Where the keys are found, and where the provider has to be told our address. */
    public const string HELP = '';

    /** name => [label, secret, help] */
    public const array FIELDS = [];

    /** Empty: the provider or the account decides. */
    public const array MONEYS = [];

    /** live, test. The same twice: the key decides. */
    public const array BASE = ['', ''];

    public const bool REFUNDS = true;

    /** Has to be told in the account of the provider. Else it goes along with every payment. */
    public const bool TOLD = false;

    public const int MINUTES = 60;

    public function __construct(protected array $set = []) {}

    /** @return array{0: ?string, 1: string, 2?: array} their number, the page, and what we need later */
    abstract public function make(Payment $one, array $who): array;

    /** @return array{0: string, 1?: ?float, 2?: ?string, 3?: array} open, busy, paid or failed; how much; which money; more to keep */
    abstract public function look(Payment $one): array;

    /** Asks for something harmless. Throws when the keys are wrong. */
    abstract public function test(): void;

    public function back(Payment $one, float $amount): void
    {
        throw new Refused(static::NAME.' has no way to pay back from here. Do it in your account there, and write it down in the shop.');
    }

    /** Only for the few whose message holds something that cannot be asked for. */
    public function heard(Payment $one, Request $request): void {}

    /** What the provider wants to read as an answer. */
    public function thanks(): string
    {
        return 'OK';
    }

    protected function on(string $key): string
    {
        return trim((string) ($this->set[$key] ?? ''));
    }

    protected function testing(): bool
    {
        return (bool) ($this->set['test'] ?? false);
    }

    protected function base(): string
    {
        return static::BASE[$this->testing() ? 1 : 0];
    }

    /** With the keys in it. */
    abstract protected function door(): PendingRequest;

    protected function plain(): PendingRequest
    {
        return Http::baseUrl($this->base())->acceptJson()->asJson()->timeout(20)->connectTimeout(8)->withoutRedirecting()->withUserAgent('Bloxent Pay');
    }

    protected function ask(string $method, string $path, array $with = [], ?PendingRequest $door = null): array
    {
        try {
            /** @var Response $answer */
            $answer = ($door ?? $this->door())->{$method}($path, $with);
        } catch (Throwable $e) {
            throw new Refused(static::NAME.' does not answer.');
        }
        $said = $answer->json();
        if (! $answer->successful()) {
            throw new Refused(static::NAME.' said '.$answer->status().': '.self::words($said, $answer->body()), $answer->status());
        }
        if (! is_array($said)) {
            throw new Refused(static::NAME.' gave an answer that cannot be read.');
        }

        return $said;
    }

    /** Asks for something that is not there. A key that is taken makes them say so, a wrong one is refused. */
    protected function probe(string $path): array
    {
        try {
            return $this->ask('get', $path);
        } catch (Refused $e) {
            return in_array($e->getCode(), [400, 404, 422], true) ? [] : throw $e;
        }
    }

    protected function phone(array $who): string
    {
        return $who['phone'] ?: ($this->on('phone') ?: throw new Refused(static::NAME.' wants a phone number, and neither the customer nor this entry has one.'));
    }

    /** The first sentence in an answer that says what is wrong. */
    protected static function words(mixed $said, string $body): string
    {
        foreach (['message', 'error.description', 'error.message', 'errors.0.detail', 'errors.0.message', 'errors.0.description', 'error.detail', 'detail', 'error_messages.0', 'errorMessage', 'error_message', 'Message', 'error', 'reason', 'err_msg', 'description'] as $path) {
            $one = is_array($said) ? data_get($said, $path) : null;
            if (is_string($one) && $one !== '') {
                return Str::limit($one, 200);
            }
        }

        return Str::limit(trim(strip_tags(is_string($said) ? $said : $body)), 120) ?: 'nothing more';
    }

    protected static function digits(string $money): int
    {
        return match (true) {
            in_array($money, ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'], true) => 0,
            in_array($money, ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'], true) => 3,
            default => 2,
        };
    }

    /** In the smallest coin. */
    protected static function small(float $amount, string $money): int
    {
        return (int) round($amount * 10 ** self::digits($money));
    }

    protected static function large(mixed $amount, string $money): ?float
    {
        return is_numeric($amount) ? round((float) $amount / 10 ** self::digits($money), 3) : null;
    }

    /** For money without cents: a price of 10.50 there would be another price. */
    protected static function whole(Payment $one): int
    {
        if (abs($one->amount - round($one->amount)) > 0.0001) {
            throw new Refused(static::NAME." takes $one->currency only in whole numbers.");
        }

        return (int) round($one->amount);
    }

    protected static function link(mixed $link): string
    {
        return is_string($link) && preg_match('~^https://[^\s"<>]+$~D', $link) === 1 ? $link : throw new Refused(static::NAME.' gave no page for paying.');
    }

    protected static function id(mixed $id): string
    {
        return is_scalar($id) && preg_match('/^[A-Za-z0-9_.:=\-]{1,180}$/D', (string) $id) === 1 ? (string) $id : throw new Refused(static::NAME.' gave no number for the payment.');
    }
}
