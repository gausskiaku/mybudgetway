@php use App\Modules\Shared\Support\Format; $cur = $workspace->currency; @endphp
<x-layouts.app :title="__('debts.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('debts.title') }}</h1>
            <p class="text-sm text-muted">{{ __('debts.subtitle') }}</p>
        </div>
        @if ($canEdit)
            <x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-sheet', 'new-debt')" data-testid="new-debt">{{ __('debts.new') }}</x-button>
        @endif
    </x-slot:header>

    @if ($iOwe->isEmpty() && $owedToMe->isEmpty() && $closed->isEmpty())
        <x-empty-state icon="debt" :title="__('debts.empty_title')" :text="__('debts.empty_text')">
            @if ($canEdit)<x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-sheet', 'new-debt')">{{ __('debts.new') }}</x-button>@endif
        </x-empty-state>
    @else
        <div class="mb-6 grid gap-3 sm:grid-cols-3" data-testid="debt-totals">
            <x-card>
                <p class="text-xs text-muted">{{ __('debts.totals.i_owe') }}</p>
                <p class="amount text-xl font-semibold {{ $totals['i_owe'] !== '0.00' ? 'text-danger' : '' }}">{{ Format::money($totals['i_owe'], $cur) }}</p>
                @if ($totals['overdue_i_owe'] > 0)<p class="text-xs text-danger">{{ trans_choice('debts.overdue_count', $totals['overdue_i_owe'], ['count' => $totals['overdue_i_owe']]) }}</p>@endif
            </x-card>
            <x-card>
                <p class="text-xs text-muted">{{ __('debts.totals.owed_to_me') }}</p>
                <p class="amount text-xl font-semibold {{ $totals['owed_to_me'] !== '0.00' ? 'text-accent' : '' }}">{{ Format::money($totals['owed_to_me'], $cur) }}</p>
                @if ($totals['overdue_owed_to_me'] > 0)<p class="text-xs text-warning">{{ trans_choice('debts.overdue_count', $totals['overdue_owed_to_me'], ['count' => $totals['overdue_owed_to_me']]) }}</p>@endif
            </x-card>
            <x-card>
                <p class="text-xs text-muted">{{ __('debts.totals.net') }}</p>
                <p class="amount text-xl font-semibold">{{ Format::money($totals['net'], $cur, signed: true) }}</p>
                <p class="text-xs text-muted">{{ __('debts.totals.net_hint') }}</p>
            </x-card>
        </div>

        @foreach (['i_owe' => $iOwe, 'owed_to_me' => $owedToMe, 'closed' => $closed] as $section => $list)
            @if ($list->isNotEmpty())
                <h2 class="mb-3 mt-6 text-sm font-semibold uppercase tracking-wide text-muted">{{ __('debts.sections.'.$section) }}</h2>
                <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-testid="debts-{{ $section }}">
                    @foreach ($list as $s)
                        @include('debts.partials.card', ['s' => $s])
                    @endforeach
                </ul>
            @endif
        @endforeach
    @endif

    @if ($canEdit)
        <x-bottom-sheet name="new-debt" :title="__('debts.new')">
            <form method="POST" action="{{ route('workspace.debts.store', $workspace) }}" class="space-y-3"
                  x-data="{ dir: @js(old('direction', 'i_owe')), through: @js(old('affects_balance', '1') === '1') }">
                @csrf
                <fieldset class="grid grid-cols-2 gap-2">
                    <legend class="sr-only">{{ __('debts.new') }}</legend>
                    @foreach (['i_owe', 'owed_to_me'] as $dir)
                        <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-[12px] border border-line px-3 py-2 text-sm has-[:checked]:border-accent has-[:checked]:bg-accent/10">
                            <input type="radio" name="direction" value="{{ $dir }}" x-model="dir" @checked(old('direction', 'i_owe') === $dir) class="accent-[var(--c-accent)]" required>
                            {{ __('debts.direction_long.'.$dir) }}
                        </label>
                    @endforeach
                </fieldset>
                @error('direction')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                <x-input name="person_name" id="d_person" :label="__('debts.person')" :placeholder="__('debts.person_placeholder')" required maxlength="120" />
                <div class="space-y-1">
                    <input type="hidden" name="affects_balance" value="0">
                    <label class="inline-flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="affects_balance" value="1" x-model="through" @checked(old('affects_balance', '1') === '1') class="size-5 accent-[var(--c-accent)]"> {{ __('debts.affects_balance') }}</label>
                    <p class="text-xs text-muted">{{ __('debts.affects_balance_hint') }}</p>
                </div>
                <div class="space-y-1.5">
                    <label for="d_amount" class="block text-sm font-medium text-fg"><span x-show="through">{{ __('debts.amount') }}</span><span x-show="! through" x-cloak>{{ __('debts.amount_existing') }}</span></label>
                    <x-input name="amount" id="d_amount" inputmode="decimal" required />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1.5">
                        <label for="d_started" class="block text-sm font-medium text-fg"><span x-show="through && dir === 'i_owe'">{{ __('debts.started_on_dir.i_owe') }}</span><span x-show="through && dir === 'owed_to_me'" x-cloak>{{ __('debts.started_on_dir.owed_to_me') }}</span><span x-show="! through" x-cloak>{{ __('debts.started_existing') }}</span></label>
                        <x-input name="started_on" id="d_started" type="date" :value="now()->toDateString()" required />
                    </div>
                    <x-input name="due_date" id="d_due" type="date" :label="__('debts.due_date')" />
                </div>
                <x-input name="note" id="d_note" :label="__('debts.note')" maxlength="1000" />
                <x-button class="w-full">{{ __('debts.create') }}</x-button>
            </form>
        </x-bottom-sheet>
    @endif
</x-layouts.app>
