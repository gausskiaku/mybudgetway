@php use App\Modules\Shared\Support\Format; $cur = $workspace->currency; @endphp
<x-layouts.app :title="$scenario->name" :workspace="$workspace">
    <x-slot:header>
        <div class="flex items-center gap-3">
            <x-button variant="ghost" size="sm" :href="route('workspace.whatif', $workspace)" icon="chevron-left" :aria-label="__('nav.whatif')" />
            <div>
                <h1 class="text-2xl font-semibold">{{ $scenario->name }}</h1>
                @if ($scenario->isApplied())
                    <p class="mt-1 inline-flex items-center gap-1 rounded-full bg-accent/15 px-2 py-0.5 text-xs font-medium text-accent" data-testid="applied-badge">
                        <x-icon name="check" class="size-3.5" />
                        @php($applierName = $scenario->applied_by === auth()->id() ? __('scenarios.applied_by_you') : $scenario->applier?->name)
                        {{ $applierName
                            ? __('scenarios.applied_badge', ['date' => Format::date($scenario->applied_at->toImmutable()), 'name' => $applierName])
                            : __('scenarios.applied_badge_no_name', ['date' => Format::date($scenario->applied_at->toImmutable())]) }}
                    </p>
                @else
                    <p class="text-sm text-muted">{{ __('scenarios.simulation_badge') }}</p>
                @endif
            </div>
        </div>
        @can('editPlan', $workspace)
            @if ($scenario->isApplied())
                <form method="POST" action="{{ route('workspace.whatif.duplicate', [$workspace, $scenario]) }}">
                    @csrf
                    <x-button variant="secondary" icon="copy">{{ __('scenarios.duplicate_as_new') }}</x-button>
                </form>
            @else
                <x-button :href="route('workspace.whatif.preview', [$workspace, $scenario])" icon="check" data-testid="apply-button">{{ __('scenarios.apply_to_plan') }}</x-button>
            @endif
        @endcan
    </x-slot:header>

    @error('scenario')<p class="mb-4 rounded-[12px] bg-warning/15 px-3 py-2 text-sm text-warning" role="alert">{{ $message }}</p>@enderror

    @if ($scenario->isApplied())
        {{-- Applied: the changes are now part of the plan. Comparing with today's
             plan would show nothing (or double-count), so show what was changed. --}}
        @php($summary = $scenario->applied_summary ?? ['entries' => [], 'rules' => []])
        <x-card :title="__('scenarios.applied_title')" :subtitle="__('scenarios.applied_text')" data-testid="applied-summary">
            @if (! empty($summary['rules']))
                <h3 class="mb-1 mt-2 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('scenarios.rule_changes_title') }}</h3>
                <ul class="divide-y divide-line text-sm">
                    @foreach ($summary['rules'] as $r)
                        <li class="flex flex-wrap justify-between gap-2 py-2"><span>{{ $r['line'] }} · {{ __('scenarios.from_month', ['month' => Format::month($r['from'].'-01')]) }}</span><span class="amount"><span class="text-muted">{{ Format::money($r['old'], $cur) }}</span> → <strong>{{ Format::money($r['new'], $cur) }}</strong></span></li>
                    @endforeach
                </ul>
            @endif
            @if (! empty($summary['entries']))
                <h3 class="mb-1 mt-4 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('scenarios.entries_changed', ['count' => count($summary['entries'])]) }}</h3>
                <ul class="divide-y divide-line text-sm">
                    @foreach (array_slice($summary['entries'], 0, 24) as $e)
                        <li class="flex flex-wrap justify-between gap-2 py-1.5"><span><span class="capitalize">{{ Format::month($e['month'].'-01', true) }}</span> · {{ $e['line'] }}</span><span class="amount"><span class="text-muted">{{ Format::money($e['old'], $cur) }}</span> → {{ Format::money($e['new'], $cur) }}</span></li>
                    @endforeach
                </ul>
            @endif
            <x-button variant="ghost" :href="route('workspace.planning', [$workspace, 'month' => $scenario->start_month->format('Y-m')])" icon="calendar" class="mt-4">{{ __('scenarios.see_plan') }}</x-button>
        </x-card>
    @else
        @livewire('scenario-builder', ['workspace' => $workspace, 'scenario' => $scenario, 'template' => $template])
    @endif
</x-layouts.app>
