@php use App\Modules\Shared\Support\Format; $cur = $workspace->currency; @endphp
<x-layouts.app :title="__('nav.goals')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('nav.goals') }}</h1>
            <p class="text-sm text-muted">{{ __('goals.subtitle') }}</p>
        </div>
        @if ($canEdit)
            <x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-sheet', 'new-goal')">{{ __('goals.new') }}</x-button>
        @endif
    </x-slot:header>

    @if ($active->isEmpty() && $paused->isEmpty() && $completed->isEmpty() && $archived->isEmpty())
        <x-empty-state icon="target" :title="__('goals.empty_title')" :text="__('goals.empty_text')">
            @if ($canEdit)<x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-sheet', 'new-goal')">{{ __('goals.new') }}</x-button>@endif
        </x-empty-state>
    @endif

    @error('goal')<p class="mb-4 rounded-[12px] bg-warning/15 px-3 py-2 text-sm text-warning" role="alert">{{ $message }}</p>@enderror

    @if ($monthly->isNotEmpty())
        {{-- Where "planned savings" comes from: one line per goal (a duplicate shows at once). --}}
        <details class="mb-4 rounded-[12px] border border-line bg-card px-4 py-3 text-sm" data-testid="monthly-savings">
            <summary class="cursor-pointer">{{ __('goals.monthly_total', ['amount' => Format::money((string) $monthly->reduce(fn ($c, $s) => $c->plus($s['goal']->monthly_amount), \Brick\Math\BigDecimal::zero())->toScale(2), $cur)]) }} <span class="text-muted">({{ trans_choice('goals.monthly_count', $monthly->count(), ['count' => $monthly->count()]) }})</span></summary>
            <ul class="mt-2 space-y-1">
                @foreach ($monthly as $s)<li class="flex justify-between gap-3"><span class="truncate">{{ $s['goal']->name }}</span><span class="amount">{{ Format::money($s['goal']->monthly_amount, $cur) }}</span></li>@endforeach
            </ul>
            <p class="mt-2 text-xs text-muted">{{ __('goals.monthly_explained') }}</p>
        </details>
    @endif
    @if ($active->isNotEmpty() || $paused->isNotEmpty() || $completed->isNotEmpty())
        <details class="mb-4 text-xs text-muted" data-testid="goal-legend">
            <summary class="inline-flex min-h-11 cursor-pointer items-center">{{ __('goals.legend') }}</summary>
            <ul class="flex flex-wrap gap-x-4 gap-y-2">
                @foreach (['active', 'late', 'paused', 'completed', 'archived'] as $state)
                    <li class="flex items-center gap-1.5">
                        @foreach ([1, 2, 3] as $prio)<span class="goal-tone goal-swatch size-3.5 rounded" data-state="{{ $state }}" data-priority="{{ $prio }}"></span>@endforeach
                        {{ __('goals.states.'.$state) }}
                    </li>
                @endforeach
            </ul>
            <p class="mt-2">{{ __('goals.legend_priority') }}</p>
        </details>
    @endif

    @foreach (['active' => $active, 'paused' => $paused, 'completed' => $completed, 'archived' => $archived] as $group => $list)
        @if ($list->isNotEmpty())
            @if ($group === 'archived')<details class="mt-8" data-testid="archived-goals"><summary class="mb-3 cursor-pointer text-sm font-semibold uppercase tracking-wide text-muted">{{ __('goals.statuses.archived') }} ({{ $list->count() }})</summary>@endif
            @if (! in_array($group, ['active', 'archived'], true))<h2 class="mb-3 mt-8 text-sm font-semibold uppercase tracking-wide text-muted">{{ __('goals.statuses.'.$group) }}</h2>@endif
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($list as $s)
                    @php
                        $g = $s['goal'];
                        $m = $s['math'];
                    @endphp
                    <a href="{{ route('workspace.goals.show', [$workspace, $g]) }}" class="goal-tone goal-card block rounded-[16px] border border-line/60 p-5 hover:border-accent/50" data-state="{{ $g->state($m) }}" data-priority="{{ $g->priority }}">
                        @include('goals.partials.badge')
                        <div class="flex items-center gap-4">
                            <x-progress-ring :pct="$m['progress_pct']" :label="__('goals.progress_label', ['pct' => Format::percent($m['progress_pct'])])" />
                            <div class="min-w-0">
                                <p class="truncate font-semibold">{{ $g->name }}</p>
                                <p class="amount text-sm">{{ Format::money($m['saved'], $cur) }} <span class="text-muted">/ {{ Format::money($m['target'], $cur) }}</span></p>
                                <p class="mt-1 text-xs text-muted">
                                    @if ($m['no_target'] ?? false) {{ __('goals.no_target') }}
                                @elseif ($m['reached']) {{ __('goals.reached') }}
                                    @elseif ($m['eta_month']) {{ __('goals.eta', ['month' => Format::month($m['eta_month'].'-01')]) }}
                                    @else {{ __('goals.no_monthly') }} @endif
                                </p>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
            @if ($group === 'archived')</details>@endif
        @endif
    @endforeach

    @if ($canEdit)
        <x-bottom-sheet name="new-goal" :title="__('goals.new')">
            <form method="POST" action="{{ route('workspace.goals.store', $workspace) }}" class="space-y-3">
                @csrf
                <x-input name="name" id="g_name" :label="__('workspaces.fields.name')" :placeholder="__('goals.name_placeholder')" required maxlength="80" />
                <div x-data="{ type: 'standard' }" class="space-y-3">
                    <x-select name="type" id="g_type" :label="__('ledger.type')" value="standard" x-model="type" :options="['standard' => __('planner.standard_goal'), 'emergency' => __('planner.emergency_type')]" />
                    <div x-show="type === 'emergency'" x-cloak class="space-y-1">
                        <x-select name="cover_months" id="g_cover" :label="__('planner.cover_months')" value="3" :options="[3 => '3', 6 => '6']" />
                        @if (isset($essentialMonthly))
                            <p class="text-xs text-muted" data-testid="emergency-suggestion">{{ __('planner.suggested_target', ['amount' => \App\Modules\Shared\Support\Format::money(\App\Modules\Insights\Services\PlannerInsights::emergencyTarget($essentialMonthly, 3), $workspace->currency), 'monthly' => \App\Modules\Shared\Support\Format::money($essentialMonthly, $workspace->currency), 'months' => 3]) }}</p>
                        @endif
                    </div>
                    <x-input name="target_amount" id="g_target" inputmode="decimal" :label="__('goals.target_amount')" x-bind:required="type !== 'emergency'" />
                </div>
                <x-input name="initial_amount" id="g_initial" inputmode="decimal" :label="__('goals.initial_amount')" :hint="__('goals.initial_hint')" />
                <x-input name="monthly_amount" id="g_monthly" inputmode="decimal" :label="__('goals.monthly_amount')" :hint="__('goals.monthly_hint')" />
                <div class="grid grid-cols-2 gap-3">
                    <x-input name="target_date" id="g_date" type="date" :label="__('goals.target_date')" />
                    <x-select name="priority" id="g_priority" :label="__('goals.priority')" value="2" :options="[1 => __('goals.priorities.1'), 2 => __('goals.priorities.2'), 3 => __('goals.priorities.3')]" />
                </div>
                <x-input name="description" id="g_desc" :label="__('planning.description')" maxlength="1000" />
                <x-button class="w-full">{{ __('goals.create') }}</x-button>
            </form>
        </x-bottom-sheet>
    @endif
</x-layouts.app>
