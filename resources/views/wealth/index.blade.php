@php
    use App\Modules\Shared\Support\Format;
    use Brick\Math\BigDecimal;
    $cur = $workspace->currency;
    $kinds = collect(\App\Modules\Wealth\Models\Asset::KINDS)->mapWithKeys(fn ($k) => [$k => __('wealth.kinds.'.$k)])->all();
    $byAsset = $current['by_asset'];
    $change = $previous ? (string) BigDecimal::of($current['net'])->minus($previous['net'])->toScale(2) : null;
@endphp
<x-layouts.app :title="__('wealth.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('wealth.title') }}</h1>
            <p class="text-sm text-muted">{{ __('wealth.subtitle') }}</p>
        </div>
        @if ($canEdit)
            <x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-sheet', 'new-asset')" data-testid="new-asset">{{ __('wealth.new_asset') }}</x-button>
        @endif
    </x-slot:header>

    <div class="space-y-4">
        <div class="grid gap-3 sm:grid-cols-3" data-testid="net-worth">
            <x-card>
                <p class="text-xs text-muted">{{ __('wealth.net_worth') }}</p>
                <p class="amount text-2xl font-semibold {{ str_starts_with($current['net'], '-') ? 'text-danger' : '' }}" data-testid="net-worth-value">{{ Format::money($current['net'], $cur) }}</p>
                @if ($change !== null && $change !== '0.00')<p class="text-xs text-muted">{{ __('wealth.change', ['amount' => Format::money($change, $cur, signed: true)]) }}</p>@endif
            </x-card>
            <x-card>
                <p class="text-xs text-muted">{{ __('wealth.assets_total') }}</p>
                <p class="amount text-xl font-semibold text-accent" data-testid="assets-total">{{ Format::money($current['assets'], $cur) }}</p>
            </x-card>
            <x-card>
                <p class="text-xs text-muted">{{ __('wealth.liabilities') }}</p>
                <p class="amount text-xl font-semibold {{ $current['liabilities'] !== '0.00' ? 'text-danger' : '' }}" data-testid="liabilities-total">{{ Format::money($current['liabilities'], $cur) }}</p>
                <p class="text-xs text-muted">{{ __('wealth.liabilities_hint') }}</p>
                @if (\App\Modules\Shared\Support\Installed::circles() && \App\Modules\Circles\Models\CircleMovement::query()->exists())<p class="mt-1 text-xs text-muted" data-testid="circle-wealth">{{ __('circles.wealth_hint') }}</p>@endif
            </x-card>
        </div>

        <x-card :title="__('wealth.assets')">
            @if ($assets->isEmpty())
                <p class="text-sm text-muted">{{ __('wealth.empty') }}</p>
            @else
                <ul class="divide-y divide-line" data-testid="assets">
                    @foreach ($assets as $a)
                        <li class="py-3" x-data="{ open: false }">
                            <div class="flex flex-wrap items-center gap-3">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-medium">{{ $a->name }}</p>
                                    <p class="text-xs text-muted">{{ __('wealth.kinds.'.$a->kind) }}</p>
                                </div>
                                <span class="amount font-semibold">{{ isset($byAsset[$a->public_id]) ? Format::money($byAsset[$a->public_id], $cur) : __('wealth.no_value') }}</span>
                                @if ($canEdit)
                                    <button type="button" class="text-sm text-accent hover:underline" x-on:click="open = ! open">{{ __('wealth.update_value') }}</button>
                                @endif
                            </div>
                            @if ($canEdit)
                                <div x-show="open" x-cloak class="mt-3 space-y-3">
                                    <form method="POST" action="{{ route('workspace.wealth.values.store', [$workspace, $a]) }}" class="flex flex-wrap items-end gap-3">
                                        @csrf
                                        <x-input name="value" id="v_{{ $a->public_id }}" inputmode="decimal" :label="__('wealth.value')" required class="min-w-32 flex-1" />
                                        <x-input name="month" id="m_{{ $a->public_id }}" type="month" :label="__('wealth.month')" :value="$month" :max="$month" />
                                        <x-button variant="secondary" icon="check">{{ __('common.save') }}</x-button>
                                    </form>
                                    <div class="flex flex-wrap gap-2">
                                        <form method="POST" action="{{ route('workspace.wealth.assets.archive', [$workspace, $a]) }}">@csrf
                                            <x-button size="sm" variant="secondary">{{ __('wealth.archive') }}</x-button>
                                        </form>
                                        <form method="POST" action="{{ route('workspace.wealth.assets.destroy', [$workspace, $a]) }}" data-confirm="{{ __('wealth.delete_confirm') }}">@csrf @method('DELETE')
                                            <x-button size="sm" variant="danger" icon="trash">{{ __('common.delete') }}</x-button>
                                        </form>
                                    </div>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        @if (count($history) > 1)
            <x-card :title="__('wealth.history')">
                <div class="h-56"><canvas data-chart='@json($chart)' role="img" aria-label="{{ __('wealth.history') }}"></canvas></div>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-sm" data-testid="net-worth-history">
                        <thead class="text-xs text-muted">
                            <tr><th class="py-1 text-left">{{ __('wealth.month') }}</th><th class="text-right">{{ __('wealth.assets_total') }}</th><th class="text-right">{{ __('wealth.liabilities') }}</th><th class="text-right">{{ __('wealth.net_worth') }}</th></tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($history as $r)
                                <tr>
                                    <td class="py-1.5">{{ Format::month($r['month'].'-01', true) }}</td>
                                    <td class="amount text-right">{{ Format::number($r['assets']) }}</td>
                                    <td class="amount text-right">{{ Format::number($r['liabilities']) }}</td>
                                    <td class="amount text-right font-semibold">{{ Format::number($r['net']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        @endif

        @if ($reconcile)
            <x-card :title="__('wealth.reconcile.title')" data-testid="reconcile">
                <p class="text-sm text-muted">{{ $lastReconciliation ? __('wealth.reconcile.last', ['date' => Format::date($lastReconciliation->reconciled_on)]) : __('wealth.reconcile.never') }}</p>
                <p class="mt-1 text-sm">{{ __('wealth.reconcile.app') }} : <span class="amount font-semibold" data-testid="app-balance">{{ Format::money($appBalance, $cur) }}</span></p>
                @if ($canEdit)
                    <form method="POST" action="{{ route('workspace.wealth.reconcile', $workspace) }}" class="mt-3 space-y-3">
                        @csrf
                        <div class="grid grid-cols-2 gap-3">
                            <x-input name="statement_balance" id="r_statement" inputmode="decimal" :label="__('wealth.reconcile.statement')" required />
                            <x-input name="month" id="r_month" type="month" :label="__('wealth.month')" :value="$month" :max="$month" :min="$workspace->startMonth()->format('Y-m')" />
                        </div>
                        @if ($assets->whereIn('kind', ['checking', 'savings'])->isNotEmpty())
                            <x-select name="asset" id="r_asset" :label="__('wealth.reconcile.account')" :placeholder="__('wealth.reconcile.none')" :options="$assets->whereIn('kind', ['checking', 'savings'])->mapWithKeys(fn ($a) => [$a->public_id => $a->name])->all()" />
                        @endif
                        <x-input name="note" id="r_note" :label="__('wealth.reconcile.note')" maxlength="300" />
                        <x-button class="w-full" icon="check" data-testid="reconcile-submit">{{ __('wealth.reconcile.save') }}</x-button>
                    </form>
                @endif
                @if ($reconciliations->isNotEmpty())
                    <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('wealth.reconcile.history') }}</h3>
                    <ul class="mt-2 divide-y divide-line text-sm" data-testid="reconciliations">
                        @foreach ($reconciliations as $r)
                            <li class="flex flex-wrap items-center gap-3 py-2">
                                <span class="w-24 shrink-0 text-muted">{{ Format::date($r->reconciled_on) }}</span>
                                <span class="min-w-0 flex-1 truncate">{{ Format::month($r->month, true) }} · {{ Format::money($r->statement_balance, $cur) }}@if ($r->asset) · {{ $r->asset->name }}@endif</span>
                                <span class="amount text-xs {{ $r->difference === '0.00' ? 'text-accent' : 'text-warning' }}">{{ $r->difference === '0.00' ? __('wealth.reconcile.ok') : __('wealth.reconcile.difference').' '.Format::money($r->difference, $cur, signed: true) }}</span>
                                @if ($canEdit)
                                    <form method="POST" action="{{ route('workspace.wealth.reconcile.destroy', [$workspace, $r]) }}" data-confirm="{{ __('wealth.reconcile.undo_confirm') }}">@csrf @method('DELETE')
                                        <button class="text-muted hover:text-danger" aria-label="{{ __('common.delete') }}"><x-icon name="undo" class="size-4" /></button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        @endif
    </div>

    @if ($canEdit)
        <x-bottom-sheet name="new-asset" :title="__('wealth.new_asset')">
            <form method="POST" action="{{ route('workspace.wealth.assets.store', $workspace) }}" class="space-y-3">
                @csrf
                <x-input name="name" id="a_name" :label="__('wealth.asset_name')" :placeholder="__('wealth.asset_placeholder')" required maxlength="120" />
                <x-select name="kind" id="a_kind" :label="__('wealth.kind')" :options="$kinds" value="checking" />
                <div class="grid grid-cols-2 gap-3">
                    <x-input name="value" id="a_value" inputmode="decimal" :label="__('wealth.value')" required />
                    <x-input name="month" id="a_month" type="month" :label="__('wealth.month')" :value="$month" :max="$month" />
                </div>
                <x-button class="w-full">{{ __('wealth.new_asset') }}</x-button>
            </form>
        </x-bottom-sheet>
    @endif
</x-layouts.app>
