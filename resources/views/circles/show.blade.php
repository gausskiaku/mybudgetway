@php
    use App\Modules\Shared\Support\Format;
    $cur = $workspace->currency;
    $c = $s['circle'];
    $owes = str_starts_with($s['position'], '-');
    $got = $s['received'] !== '0.00';
@endphp
<x-layouts.app :title="$c->name" :workspace="$workspace">
    <x-slot:header>
        <div class="flex items-center gap-3">
            <x-button variant="ghost" size="sm" :href="route('workspace.circles', $workspace)" icon="chevron-left" :aria-label="__('circles.title')" />
            <div>
                <h1 class="break-words text-2xl font-semibold">{{ $c->name }}</h1>
                <p class="text-sm text-muted">{{ __('circles.line', ['count' => $c->rounds, 'amount' => Format::money($c->contribution, $cur), 'frequency' => mb_strtolower(__('planning.frequencies.'.$c->frequency))]) }}</p>
            </div>
        </div>
    </x-slot:header>
    <div class="mb-4">@include('circles.partials.bulb')</div>
    @error('circle')<p class="mb-4 rounded-[12px] bg-warning/15 px-3 py-2 text-sm text-warning" role="alert">{{ $message }}</p>@enderror

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <x-card>
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <div><p class="text-xs text-muted">{{ __('circles.paid') }}</p><p class="amount font-semibold">{{ Format::money($s['paid'], $cur) }}</p></div>
                    <div><p class="text-xs text-muted">{{ __('circles.received') }}</p><p class="amount font-semibold">{{ Format::money($s['received'], $cur) }}</p></div>
                    <div data-testid="circle-position"><p class="text-xs text-muted">{{ $owes ? __('circles.i_owe') : __('circles.owed_to_me') }}</p><p class="amount font-semibold {{ $owes ? 'text-danger' : 'text-accent' }}">{{ Format::money(ltrim($s['position'], '-'), $cur) }}</p></div>
                    <div><p class="text-xs text-muted">{{ __('circles.to_pay') }}</p><p class="amount font-semibold">{{ Format::money($s['to_pay'], $cur) }}</p></div>
                </div>
                <p class="mt-4 text-sm">{{ $c->status === 'lost' ? __('circles.advice_lost') : ($got ? __('circles.advice_after', ['amount' => Format::money($s['to_pay'], $cur), 'date' => Format::date($s['end_date'])]) : __('circles.advice_before', ['payout' => Format::money($c->payout, $cur), 'date' => Format::date($s['payout_date']), 'round' => $c->my_round])) }}</p>
            </x-card>

            <x-card :title="__('circles.calendar')" padding="p-0">
                <ul class="divide-y divide-line">
                    @foreach ($s['turns'] as $t)
                        @php($payout = $t['type'] === 'payout')
                        <li class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-3 text-sm sm:px-5 {{ $payout ? 'bg-accent/10' : '' }}" data-testid="circle-turn" data-state="{{ $t['state'] }}">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-elevated text-xs font-semibold">{{ $t['round'] }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">{{ __('circles.types.'.$t['type']) }}</span>
                                <span class="block text-xs {{ $t['state'] === 'late' ? 'text-warning' : 'text-muted' }}">{{ Format::date($t['movement']?->occurred_on ?? $t['date']) }} · {{ __('circles.states.'.$t['state'].($t['state'] === 'done' ? '_'.$t['type'] : '')) }}</span>
                            </span>
                            <span class="amount order-2 w-full pl-11 font-semibold sm:order-none sm:w-auto sm:pl-0 {{ $payout ? 'text-accent' : '' }}">{{ $payout ? '+' : '−' }}{{ Format::money($t['movement']?->amount ?? $t['amount'], $cur) }}</span>
                            @if ($t['movement'] && ! $t['movement']->counts)
                            @elseif ($t['movement'] && $canEdit)
                                <form method="POST" action="{{ route('workspace.circles.undo', [$workspace, $c, $t['movement']]) }}" data-confirm="{{ __('circles.undo_confirm') }}" data-confirm-title="{{ __('common.dialog.title') }}" data-confirm-action="{{ __('common.undo') }}">@csrf @method('DELETE')
                                    <button class="flex size-11 items-center justify-center rounded-lg text-muted hover:bg-elevated hover:text-fg" aria-label="{{ __('common.undo') }}"><x-icon name="undo" class="size-4" /></button>
                                </form>
                            @elseif (in_array($t['state'], ['late', 'upcoming'], true) && $canConfirm)
                                <button type="button" x-data x-on:click="$dispatch('open-sheet', 'turn-{{ $t['round'].$t['type'] }}')" class="inline-flex size-11 items-center justify-center rounded-full text-muted hover:bg-elevated" aria-label="{{ __('circles.other') }}"><x-icon name="edit" class="size-4" /></button>
                    @push('sheets')
                        <x-bottom-sheet :name="'turn-'.$t['round'].$t['type']" :title="__('circles.types.'.$t['type'])">
                            <form method="POST" action="{{ route('workspace.circles.confirm', [$workspace, $c, $t['round'], $t['type']]) }}" class="space-y-3">
                                @csrf
                                <x-input name="amount" :id="'ta_'.$t['round'].$t['type']" inputmode="decimal" :label="__('finance.amount')" :value="Format::input($t['amount'])" required />
                                <x-input name="occurred_on" :id="'td_'.$t['round'].$t['type']" type="date" :label="__('ledger.date')" :value="now()->toDateString()" required />
                                <x-button class="w-full">{{ __('circles.actions.'.$t['type']) }}</x-button>
                            </form>
                        </x-bottom-sheet>
                    @endpush
                                <form method="POST" action="{{ route('workspace.circles.confirm', [$workspace, $c, $t['round'], $t['type']]) }}">@csrf
                                    <button class="min-h-11 rounded-[12px] px-3 font-semibold {{ $t['state'] === 'late' ? 'bg-accent text-accent-contrast' : 'bg-elevated' }}">{{ __('circles.actions.'.$t['type']) }}</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>

        <div class="space-y-4">
            <x-card :title="__('circles.advice_title')">
                <ul class="list-disc space-y-2 pl-5 text-sm text-muted">
                    <li>{{ __('circles.how_2') }}</li>
                    <li>{{ __('circles.advice_goal', ['reserve' => Format::money($s['reserve'], $cur), 'free' => Format::money($s['free'], $cur)]) }}</li>
                    <li>{{ __('circles.advice_reserve') }}</li>
                    <li>{{ __('circles.advice_risk') }}</li>
                </ul>
            </x-card>
            @if ($canEdit)
                <x-card :title="__('common.edit')">
                    <form method="POST" action="{{ route('workspace.circles.update', [$workspace, $c]) }}" class="space-y-3">
                        @csrf @method('PUT')
                        <x-input name="name" id="ce_name" :label="__('workspaces.fields.name')" :value="$c->name" required maxlength="80" />
                        <x-input name="my_round" id="ce_round" type="number" min="1" :max="$c->rounds" :label="__('circles.my_round')" :value="$c->my_round" required />
                        <x-input name="note" id="ce_note" :label="__('ledger.notes')" :value="$c->note" maxlength="500" />
                        <x-button variant="secondary" class="w-full">{{ __('common.save') }}</x-button>
                    </form>
                    <form method="POST" action="{{ route('workspace.circles.status', [$workspace, $c]) }}" class="mt-3" @if ($c->status === 'active') data-confirm="{{ $owes ? __('circles.end_owing', ['amount' => Format::money($s['to_pay'], $cur)]) : __('circles.end_confirm') }}" data-confirm-title="{{ __('circles.end') }}" data-confirm-action="{{ __('circles.end') }}" @endif>
                        @csrf
                        <input type="hidden" name="status" value="{{ $c->status === 'active' ? 'ended' : 'active' }}">
                        <x-button variant="ghost" class="w-full">{{ $c->status === 'active' ? __('circles.end') : __('circles.reopen') }}</x-button>
                    </form>
                    @if ($c->status === 'active' && ! $got)
                        <form method="POST" action="{{ route('workspace.circles.status', [$workspace, $c]) }}" data-confirm="{{ __('circles.lost_confirm') }}" data-confirm-title="{{ __('circles.lost') }}" data-confirm-action="{{ __('common.dialog.action') }}">@csrf
                            <input type="hidden" name="status" value="lost">
                            <x-button variant="ghost" class="w-full">{{ __('circles.lost') }}</x-button>
                        </form>
                    @endif
                    @if ($s['deletable'])
                        <form method="POST" action="{{ route('workspace.circles.destroy', [$workspace, $c]) }}" class="mt-2" data-confirm="{{ __('common.dialog.irreversible') }}">
                            @csrf @method('DELETE')
                            <x-button variant="danger" icon="trash" class="w-full">{{ __('common.delete') }}</x-button>
                        </form>
                    @endif
                </x-card>
            @endif
        </div>
    </div>
</x-layouts.app>
