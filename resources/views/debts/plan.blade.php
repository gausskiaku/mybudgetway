@php use App\Modules\Shared\Support\Format; $cur = $workspace->currency; $labels = collect($plan['debts'])->pluck('label', 'key'); @endphp
<x-layouts.app :title="__('debts.plan.title')" :workspace="$workspace">
    <x-slot:header>
        <div class="flex items-center gap-3">
            <x-button variant="ghost" size="sm" :href="route('workspace.debts', $workspace)" icon="chevron-left" :aria-label="__('debts.title')" />
            <h1 class="text-2xl font-semibold">{{ __('debts.plan.title') }}</h1>
        </div>
    </x-slot:header>

    @if ($plan['debts'] === [])
        <x-empty-state icon="debt" :title="__('debts.plan.empty')" />
    @else
        <div class="space-y-4">
            <x-card>
                <form method="GET" action="{{ route('workspace.debts.plan', $workspace) }}" class="flex flex-wrap items-end gap-3">
                    <x-input name="budget" id="plan_budget" inputmode="decimal" :label="__('debts.plan.budget')" :value="Format::input($plan['budget'])" class="min-w-40 flex-1" />
                    <x-button variant="secondary">{{ __('debts.plan.compare') }}</x-button>
                </form>
                <p class="mt-2 text-xs text-muted">{{ __('debts.plan.minimums', ['amount' => Format::money($plan['minimums'], $cur)]) }}</p>
            </x-card>

            <div class="grid gap-3 sm:grid-cols-3" data-testid="debt-strategies">
                @foreach (['avalanche', 'snowball', 'minimum'] as $name)
                    @php $r = $plan['strategies'][$name]; @endphp
                    <x-card data-testid="strategy-{{ $name }}">
                        <p class="font-semibold">{{ __('debts.plan.strategies.'.$name) }}</p>
                        <p class="text-xs text-muted">{{ __('debts.plan.descriptions.'.$name) }}</p>
                        <dl class="mt-3 space-y-1 text-sm">
                            <div class="flex justify-between gap-2"><dt class="text-muted">{{ __('debts.plan.end') }}</dt><dd class="font-semibold">{{ $plan['ends'][$name] ? Format::month($plan['ends'][$name]) : __('debts.plan.never') }}</dd></div>
                            @if ($r['paid_off'])<div class="flex justify-between gap-2"><dt class="text-muted">{{ __('debts.plan.months') }}</dt><dd>{{ trans_choice('debts.plan.months_value', $r['months'], ['count' => $r['months']]) }}</dd></div>@endif
                            <div class="flex justify-between gap-2"><dt class="text-muted">{{ __('debts.plan.interest') }}</dt><dd class="amount font-semibold" data-testid="interest-{{ $name }}">{{ Format::money($r['total_interest'], $cur) }}</dd></div>
                        </dl>
                        @if ($name !== 'minimum')
                            <p class="mt-2 text-xs text-muted">{{ __('debts.plan.order') }} : {{ collect($r['order'])->map(fn ($k) => $labels[$k] ?? '')->implode(' → ') }}</p>
                        @endif
                    </x-card>
                @endforeach
            </div>

            @if (\Brick\Math\BigDecimal::of($plan['saving'])->isPositive())
                <p class="text-sm text-accent" data-testid="avalanche-saving">{{ __('debts.plan.saving', ['amount' => Format::money($plan['saving'], $cur)]) }}</p>
            @endif

            <x-card :title="__('debts.plan.debts')">
                <ul class="divide-y divide-line text-sm">
                    @foreach ($plan['debts'] as $d)
                        <li class="flex flex-wrap items-center gap-3 py-2">
                            <span class="min-w-0 flex-1 truncate font-medium">{{ $d['label'] }} <span class="text-xs text-muted">{{ __('debts.kinds.'.$d['kind']) }}</span></span>
                            <span class="text-xs text-muted">{{ Format::rate($d['rate'] ?? '0') }}</span>
                            <span class="text-xs text-muted">{{ $d['minimum'] !== null ? Format::money($d['minimum'], $cur).' '.__('debts.plan.per_month') : __('debts.plan.no_minimum') }}</span>
                            <span class="amount font-semibold">{{ Format::money($d['balance'], $cur) }}</span>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>
    @endif
</x-layouts.app>
