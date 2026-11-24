@php use App\Modules\Shared\Support\Format; $cur = $workspace->currency; @endphp
<x-layouts.app :title="__('scenarios.compare')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('scenarios.compare') }}</h1>
            <p class="text-sm text-muted">{{ __('scenarios.compare_subtitle') }}</p>
        </div>
        <x-button variant="ghost" :href="route('workspace.whatif', $workspace)" icon="chevron-left">{{ __('nav.whatif') }}</x-button>
    </x-slot:header>

    <form method="GET" class="mb-6 flex flex-wrap items-end gap-2">
        @for ($i = 0; $i < 3; $i++)
            <label class="text-xs text-muted">{{ __('scenarios.scenario_n', ['n' => $i + 1]) }}
                <select name="ids[]" class="mt-1 block h-10 rounded-[12px] border border-line bg-surface px-2 text-sm text-fg">
                    <option value="">—</option>
                    @foreach ($all as $s)
                        <option value="{{ $s->public_id }}" @selected(($selected[$i] ?? null) === $s->public_id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </label>
        @endfor
        <x-button size="sm">{{ __('scenarios.compare') }}</x-button>
    </form>

    @if ($results->isEmpty())
        <x-empty-state icon="chart" :title="__('scenarios.compare_empty')" />
    @else
        <x-card class="mb-6">
            <div class="h-72"><canvas data-chart='@json($chart)' role="img" aria-label="{{ __('scenarios.chart_aria') }}"></canvas></div>
        </x-card>
        <div class="grid gap-4 md:grid-cols-3">
            @foreach ($results as $r)
                @php($c = $r['cmp'])
                <x-card :title="$r['scenario']->name">
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-muted">{{ __('scenarios.end_balance_scenario') }}</dt><dd><x-amount :value="$c['scenario_end']" :currency="$cur" size="sm" :show-label="false" /></dd></div>
                        <div class="flex justify-between"><dt class="text-muted">{{ __('scenarios.difference') }}</dt><dd><x-amount :value="$c['delta_end']" :currency="$cur" size="sm" :show-label="false" /></dd></div>
                        <div class="flex justify-between"><dt class="text-muted">{{ __('scenarios.lowest_point') }}</dt><dd class="text-right"><x-amount :value="$c['scenario_lowest']['amount'] ?? '0'" :currency="$cur" size="sm" :show-label="false" /><br><span class="text-xs capitalize text-muted">{{ isset($c['scenario_lowest']['month']) ? Format::month($c['scenario_lowest']['month'].'-01') : '' }}</span></dd></div>
                        <div class="flex justify-between"><dt class="text-muted">{{ __('scenarios.first_deficit_label') }}</dt><dd class="capitalize">{{ $c['scenario_first_deficit'] ? Format::month($c['scenario_first_deficit'].'-01') : __('scenarios.none') }}</dd></div>
                    </dl>
                    <a href="{{ route('workspace.whatif.show', [$workspace, $r['scenario']]) }}" class="mt-3 block text-sm text-mint hover:underline">{{ __('scenarios.open') }}</a>
                </x-card>
            @endforeach
        </div>
    @endif
</x-layouts.app>
