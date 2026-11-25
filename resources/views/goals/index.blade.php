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

    @if ($active->isEmpty() && $paused->isEmpty() && $completed->isEmpty())
        <x-empty-state icon="target" :title="__('goals.empty_title')" :text="__('goals.empty_text')">
            @if ($canEdit)<x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-sheet', 'new-goal')">{{ __('goals.new') }}</x-button>@endif
        </x-empty-state>
    @endif

    @foreach (['active' => $active, 'paused' => $paused, 'completed' => $completed] as $group => $list)
        @if ($list->isNotEmpty())
            @if ($group !== 'active')<h2 class="mb-3 mt-8 text-sm font-semibold uppercase tracking-wide text-muted">{{ __('goals.statuses.'.$group) }}</h2>@endif
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($list as $s)
                    @php
                        $g = $s['goal'];
                        $m = $s['math'];
                    @endphp
                    <a href="{{ route('workspace.goals.show', [$workspace, $g]) }}" class="block rounded-[16px] border border-line/60 bg-card p-5 hover:border-accent/50">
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
