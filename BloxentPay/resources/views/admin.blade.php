@php
    use Paymenter\Extensions\Gateways\BloxentPay\Admin\Pages\Pay; use Paymenter\Extensions\Gateways\BloxentPay\{Entries, Till};
    $local = ! str_starts_with(url('/'), 'https://');
@endphp
<x-filament-panels::page>
@include('bxpay::look')
<div class="bxy">
    <div class="bxy-set" role="tablist">@foreach (Pay::TABS as $key => $name)<button type="button" role="tab" class="bxy-key" wire:key="tab-{{ $key }}" aria-selected="{{ $on === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')">{{ $name }}{{ $key === 'mine' && $rows->isNotEmpty() ? ' ('.$rows->count().')' : ($key === 'payments' && $wait ? " ($wait)" : '') }}</button>@endforeach</div>

    @if ($on === 'mine')
    @if ($local)<section class="bxy-box" wire:key="local"><h2>Your shop is not on https yet</h2><p class="bxy-soft">The address of the shop is {{ url('/') }}. Most providers send customers back only to an address with https, and they cannot tell the shop of a payment that they cannot reach.</p></section>@endif
    <div class="bxy-two" wire:key="rows" style="align-items: stretch">
    @forelse ($rows as $row)
    @php
        $kind = Till::WAYS[Entries::of($row, 'way')]; $said = Entries::of($row, 'tested'); $live = Entries::of($row, 'on');
        [$tone, $word] = ! $live ? ['is-off', 'Turned off'] : ($said === 'good' ? ['is-on', 'In the checkout'] : ['is-bad', $said ? 'Does not work yet' : 'Not tested yet']);
    @endphp
    <section class="bxy-box" wire:key="row-{{ $row->id }}">
        <div class="bxy-row"><h2>{{ $row->name }}</h2><span class="bxy-state {{ $tone }}">{{ $word }}</span></div>
        @if ($live && $said && $said !== 'good')<p class="is-bad" style="font-size: .875rem">{{ $said }}</p>@endif
        <dl class="bxy-facts">
            @if ($row->name !== $kind::NAME)<dt>Provider</dt><dd>{{ $kind::NAME }}</dd>@endif
            @if ($kind::BASE[0] !== $kind::BASE[1])<dt>Account</dt><dd>{{ Entries::of($row, 'test') ? 'Test, no real money' : 'Live' }}</dd>@endif
            <dt>Bills in</dt><dd>{{ Entries::of($row, 'moneys') ?: (implode(', ', $kind::MONEYS) ?: 'Every currency your account takes') }}</dd>
            @if (Entries::of($row, 'lands'))<dt>Customers from</dt><dd>{{ Entries::of($row, 'lands') }}</dd>@endif
            <dt>Last 30 days</dt><dd>@forelse ($sums[$row->id] ?? [] as $sum){{ $loop->first ? '' : ', ' }}{{ number_format((float) $sum->total, 2, '.', ',') }} {{ $sum->currency }} <span class="bxy-soft">in {{ $sum->many }} {{ $sum->many === 1 ? 'payment' : 'payments' }}</span>@empty Nothing yet @endforelse</dd>
            <dt>Refunds</dt><dd>{{ $kind::REFUNDS ? 'From the bill, in the shop' : 'In your account at '.$kind::NAME }}</dd>
            @if ($kind::TOLD)<dt>Webhook address</dt><dd x-data="{ done: false }"><code style="overflow-wrap: anywhere; user-select: all">{{ route('bxpay.all', ['gateway' => $row->id]) }}</code> <button type="button" class="bxy-key" style="padding: .1rem .5rem" x-on:click="navigator.clipboard.writeText(@js(route('bxpay.all', ['gateway' => $row->id]))).then(() => { done = true; setTimeout(() => done = false, 1500) })" x-text="done ? 'Copied' : 'Copy'">Copy</button><br><span class="bxy-soft">Put it in at {{ $kind::NAME }} for payments. Without it the shop asks by itself every minute.</span></dd>@endif
            @if ($at = Entries::of($row, 'tested_at'))<dt>Tested</dt><dd>{{ \Illuminate\Support\Carbon::parse($at)->diffForHumans() }}</dd>@endif
        </dl>
        @if ($may)<div class="bxy-set" style="gap: .5rem">{{ ($this->setAction)(['id' => $row->id]) }}{{ ($this->testAction)(['id' => $row->id]) }}{{ ($this->turnAction)(['id' => $row->id]) }}{{ ($this->dropAction)(['id' => $row->id]) }}</div>@endif
    </section>
    @empty
    <section class="bxy-box" wire:key="none"><h2>No provider yet</h2><p class="bxy-soft">Choose one under "Add a provider". You need an account there; the shop asks for the keys, tries them, and shows the provider in the checkout as soon as they are right.</p></section>
    @endforelse
    </div>

    @elseif ($on === 'add')
    <p class="bxy-soft" wire:key="about">The shop tries the keys as soon as you save. Until they are right, no customer sees the provider.</p>
    @foreach (Entries::GROUPS as $group => $ways)
    <section class="bxy-box" wire:key="group-{{ $loop->index }}"><h2>{{ $group }}</h2><div class="bxy-list">@foreach ($ways as $way)@php($kind = Till::WAYS[$way])<div class="bxpay-one" wire:key="way-{{ $way }}"><span><b>{{ $kind::NAME }}</b><br><span class="bxy-soft">{{ Entries::ABOUT[$way] }}. {{ $kind::MONEYS === [] ? 'Every currency your account takes' : implode(', ', array_slice($kind::MONEYS, 0, 8)).(count($kind::MONEYS) > 8 ? ' and '.(count($kind::MONEYS) - 8).' more' : '') }}.{{ $kind::REFUNDS ? '' : ' Refunds are done there.' }}</span></span>@if ($may){{ ($this->setAction)(['way' => $way]) }}@endif</div>@endforeach</div></section>
    @endforeach

    @else
    <div class="bxy-fields" wire:key="find"><label style="flex: 1 1 16rem">Search<input type="search" wire:model.live.debounce.400ms="search" placeholder="Bill, mail address or number of the payment" maxlength="120"></label><label>State<select wire:model.live="state"><option value="">All</option>@foreach (Pay::STATES as $key => [$name])<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label></div>
    <section class="bxy-box" wire:key="payments">@if ($list->isEmpty())<p class="bxy-soft">{{ $search !== '' || $state !== '' ? 'Nothing fits.' : 'No payment yet. The first one appears as soon as a customer goes to a provider.' }}</p>@else
        <style>@media (max-width: 40rem) { .bxpay-list table { min-width: 0; } .bxpay-list :is(table, tbody) { display: block; } .bxpay-list thead { display: none; } .bxpay-list tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .35rem .75rem; padding-block: .75rem; } .bxpay-list tr td { padding: 0; border: 0; overflow-wrap: anywhere; } .bxpay-list td:nth-child(1) { order: 1; } .bxpay-list td:nth-child(4) { order: 2; text-align: end; } .bxpay-list td:nth-child(2) { order: 3; } .bxpay-list td:nth-child(3) { order: 4; text-align: end; white-space: nowrap; } .bxpay-list td:nth-child(5) { order: 5; } .bxpay-list td:nth-child(6) { order: 6; text-align: end; } .bxpay-list tr:first-child { border: 0; padding-top: 0; } .bxpay-list tr + tr { border-top: 1px solid var(--bxy-line, rgb(128 128 128 / .25)); } } .bxpay-list td:nth-child(3) { white-space: nowrap; }</style><div class="bxy-wide bxpay-list"><table><thead><tr><th>Bill</th><th>Provider</th><th>State</th><th class="is-sum">Amount</th><th>Begun</th><th></th></tr></thead><tbody>
        @foreach ($list as $one)<tr wire:key="pay-{{ $one->id }}"><td><a href="{{ \App\Admin\Resources\InvoiceResource::getUrl('edit', ['record' => $one->invoice_id]) }}" style="text-decoration: underline">{{ $one->invoice?->number ?: $one->invoice_id }}</a><br><span class="bxy-soft">{{ $one->invoice?->user?->email }}</span></td><td>{{ $one->gateway?->name ?? (isset(Till::WAYS[$one->way]) ? Till::WAYS[$one->way]::NAME : $one->way) }}<br><span class="bxy-soft" style="overflow-wrap: anywhere">{{ $one->theirs }}</span></td><td><span class="bxy-state {{ Pay::STATES[$one->state][1] ?? 'is-off' }}">{{ Pay::STATES[$one->state][0] ?? $one->state }}</span>@if ($one->wrong)<br><span class="bxy-soft">{{ $one->wrong }}</span>@endif @if ($one->extra['back'] ?? 0)<br><span class="bxy-soft">{{ number_format($one->extra['back'], 2) }} went back</span>@endif</td><td class="is-sum">{{ number_format($one->amount, 2) }} {{ $one->currency }}@if ($one->booked_at && $one->paid !== null && abs($one->paid - $one->amount) > 0.001)<br><span class="bxy-soft">{{ number_format($one->paid, 2) }} paid</span>@endif</td><td>{{ $one->created_at->format('j M Y, H:i') }}</td><td class="is-sum">@if ($may && ! $one->booked_at && $one->theirs && $one->gateway && ! $one->gateway->trashed()){{ ($this->askAction)(['id' => $one->id]) }}@endif</td></tr>@endforeach
        </tbody></table></div>@if ($rest)<div><button type="button" class="bxy-key" wire:click="$set('more', {{ $more + 1 }})">Show more</button></div>@endif @endif</section>
    @endif
    <p class="bxy-soft" wire:key="by">Bloxent by <a href="https://zrzur.com" target="_blank" rel="noopener" style="text-decoration: underline">zrzur.com</a></p>
</div>
<style>.bxpay-one { display: flex; align-items: center; justify-content: space-between; gap: 1rem; } .bxpay-one > :last-child { flex: none; }</style>
</x-filament-panels::page>
