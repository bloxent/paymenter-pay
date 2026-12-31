<?php

namespace Paymenter\Extensions\Gateways\BloxentPay\Admin\Pages;

use App\Models\Gateway;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
use Filament\Support\Exceptions\Halt;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Gateways\BloxentPay\Entries;
use Paymenter\Extensions\Gateways\BloxentPay\Models\Payment;
use Paymenter\Extensions\Gateways\BloxentPay\Refused;
use Paymenter\Extensions\Gateways\BloxentPay\Till;
use Paymenter\Extensions\Gateways\BloxentPay\Ways;

/** The providers of the shop, what came in over them, and the list to choose from. */
class Pay extends Page
{
    public const array TABS = ['mine' => 'Your providers', 'add' => 'Add a provider', 'payments' => 'Payments'];

    public const array STATES = ['open' => ['Not paid yet', 'is-off'], 'busy' => ['On its way', 'is-wait'], 'paid' => ['Paid', 'is-on'], 'failed' => ['Did not work', 'is-bad'], 'other' => ['Look at it', 'is-bad']];

    protected string $view = 'bxpay::admin';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-bank-card-line';

    protected static ?string $title = 'Pay';

    protected static ?string $slug = 'bloxent-pay';

    #[Url]
    public string $tab = '';

    #[Url]
    public string $search = '';

    #[Url]
    public string $state = '';

    public int $more = 1;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxpay.view');
    }

    private static function may(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxpay.update');
    }

    private static function row(array $arguments): Gateway
    {
        $row = Gateway::where('extension', 'BloxentPay')->with('settings')->findOrFail($arguments['id'] ?? 0);
        abort_unless(isset(Till::WAYS[Entries::of($row, 'way') ?? '']), 404);

        return $row;
    }

    /** @return class-string<\Paymenter\Extensions\Gateways\BloxentPay\Way> */
    private static function kind(array $arguments): string
    {
        // Filament asks for headings also before anything was pressed.
        return Till::WAYS[$arguments['way'] ?? ''] ?? (isset($arguments['id']) ? Till::WAYS[Entries::of(self::row($arguments), 'way')] : Ways\Revolut::class);
    }

    private function tell(Gateway $row): void
    {
        $said = Entries::test($row);
        $said === 'good'
            ? Notification::make()->title("$row->name works")->body('The keys are right. Customers can choose it now.')->success()->send()
            : Notification::make()->title("$row->name does not work yet")->body($said)->danger()->persistent()->send();
    }

    public function setAction(): Action
    {
        return Action::make('set')->label(fn (array $arguments): string => isset($arguments['id']) ? 'Change' : 'Set up')->size('sm')->color('gray')->authorize(fn (): bool => self::may())
            ->modalHeading(fn (array $arguments): string => self::kind($arguments)::NAME)->modalDescription(fn (array $arguments): string => self::kind($arguments)::HELP)->modalWidth(Width::TwoExtraLarge)->modalSubmitActionLabel('Save and test')
            ->fillForm(function (array $arguments): array {
                $kind = self::kind($arguments);
                if (! isset($arguments['id'])) {
                    $name = $kind::NAME;
                    for ($n = 2; Gateway::where('name', $name)->exists(); $n++) {
                        $name = $kind::NAME." $n";
                    }

                    return ['name' => $name, 'set' => ['test' => false]];
                }
                $row = self::row($arguments);
                $set = $row->settings->pluck('value', 'key')->all();
                // What is secret never goes back to the browser.
                foreach ($kind::FIELDS as $key => [, $secret]) {
                    if ($secret) {
                        unset($set[$key]);
                    }
                }

                return ['name' => $row->name, 'set' => array_intersect_key($set, $kind::FIELDS + array_flip(['moneys', 'lands', 'least', 'most'])) + ['test' => (bool) ($set['test'] ?? false)]];
            })
            ->schema(function (array $arguments): array {
                $kind = self::kind($arguments);
                $there = isset($arguments['id']) ? self::row($arguments)->settings->pluck('value', 'key') : collect();
                $fields = [TextInput::make('name')->label('Name in the checkout')->required()->maxLength(80)->helperText('Customers read it.')];
                foreach ($kind::FIELDS as $key => [$label, $secret, $help]) {
                    $kept = $secret && filled($there->get($key));
                    $fields[] = $key === 'region'
                        ? Select::make('set.region')->label($label)->native(false)->required()->default('egypt')->options(['egypt' => 'Egypt', 'saudi' => 'Saudi Arabia', 'emirates' => 'United Arab Emirates'])
                        : TextInput::make("set.$key")->label($label)->maxLength(3000)->autocomplete($secret ? 'new-password' : 'off')->when($secret, fn (TextInput $one): TextInput => $one->password()->revealable())->required(! $kept && $help === '')->helperText($kept ? 'Saved. Leave it empty to keep it.' : ($help ?: null));
                }
                if ($kind::BASE[0] !== $kind::BASE[1]) {
                    $fields[] = Toggle::make('set.test')->label('Test account')->helperText('For the keys of the sandbox. No real money moves.');
                }

                return [...$fields, Section::make('Who sees it')->collapsible()->collapsed()->compact()->schema([
                    Grid::make(2)->schema([
                        TextInput::make('set.moneys')->label('Only for bills in')->placeholder('EUR, USD')->maxLength(200)->helperText($kind::MONEYS === [] ? 'Empty: in every money.' : 'Possible here: '.implode(', ', $kind::MONEYS)),
                        TextInput::make('set.lands')->label('Only for customers from')->placeholder('DE, AT')->maxLength(400)->helperText('Codes of countries. Whoever has none in the account sees it too.'),
                        TextInput::make('set.least')->label('From this amount on')->numeric()->minValue(0),
                        TextInput::make('set.most')->label('Up to this amount')->numeric()->minValue(0),
                    ]),
                ])];
            })
            ->action(function (array $data, array $arguments): void {
                try {
                    $row = isset($arguments['id']) ? self::row($arguments) : null;
                    $row = Entries::save($row, $row ? Entries::of($row, 'way') : (string) $arguments['way'], (string) $data['name'], $data['set'] ?? []);
                } catch (Refused $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    throw new Halt;
                }
                $this->tab = 'mine';
                $this->tell($row);
            });
    }

    public function testAction(): Action
    {
        return Action::make('test')->label('Test')->size('sm')->color('gray')->authorize(fn (): bool => self::may())->action(fn (array $arguments) => $this->tell(self::row($arguments)));
    }

    public function turnAction(): Action
    {
        return Action::make('turn')->label(fn (array $arguments): string => isset($arguments['id']) && Entries::of(self::row($arguments), 'on') ? 'Turn off' : 'Turn on')->size('sm')->color('gray')->authorize(fn (): bool => self::may())->action(function (array $arguments): void {
            $row = self::row($arguments);
            Entries::put($row, ['on' => Entries::of($row, 'on') ? '' : '1']);
        });
    }

    public function dropAction(): Action
    {
        return Action::make('drop')->label('Remove')->size('sm')->color('danger')->link()->authorize(fn (): bool => self::may())->requiresConfirmation()->modalDescription('Customers cannot choose it any more, and its keys are forgotten. What was paid stays in the bills. Open payments are no longer looked at.')->action(function (array $arguments): void {
            $row = self::row($arguments);
            $row->settings()->whereNotIn('key', ['way', 'row'])->delete();
            $row->delete();
            Notification::make()->title('Removed')->success()->send();
        });
    }

    public function askAction(): Action
    {
        return Action::make('ask')->label('Ask again')->size('sm')->color('gray')->authorize(fn (): bool => self::may())->action(function (array $arguments): void {
            $one = Payment::findOrFail($arguments['id'] ?? 0);
            try {
                $one = Till::settle($one);
                Notification::make()->title(self::STATES[$one->state][0])->body($one->wrong)->success()->send();
            } catch (Refused $e) {
                $one->update(['wrong' => mb_substr($e->getMessage(), 0, 280)]);
                Notification::make()->title('No answer that helps')->body($e->getMessage())->danger()->send();
            }
        });
    }

    protected function getViewData(): array
    {
        $rows = Entries::all();
        $on = isset(self::TABS[$this->tab]) ? $this->tab : ($rows->isEmpty() ? 'add' : 'mine');
        $sums = Payment::whereNotNull('booked_at')->where('booked_at', '>', now()->subDays(30))->selectRaw('gateway_id, currency, count(*) as many, sum(paid) as total')->groupBy('gateway_id', 'currency')->get()->groupBy('gateway_id');
        $list = $on !== 'payments' ? collect() : Payment::with('invoice.user', 'gateway')->when(isset(self::STATES[$this->state]), fn ($q) => $q->where('state', $this->state))
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q->where('ours', trim($this->search))->orWhere('theirs', trim($this->search))->orWhereHas('invoice', fn ($q) => $q->where('number', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%')->orWhereHas('user', fn ($q) => $q->where('email', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%')))))
            ->latest('id')->limit(30 * max(1, min($this->more, 20)) + 1)->get();

        return ['on' => $on, 'rows' => $rows, 'sums' => $sums, 'list' => $list->take(30 * max(1, min($this->more, 20))), 'rest' => $list->count() > 30 * max(1, min($this->more, 20)), 'may' => self::may(), 'wait' => Payment::where('state', 'other')->count()];
    }
}
