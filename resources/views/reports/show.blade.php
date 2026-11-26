@php
    use App\Modules\Shared\Support\Format;
    $cur = $workspace->currency;
    $t = $report['totals'];
    $p = $report['previous'];
    $query = ['from' => $from, 'to' => $to];
@endphp
<x-layouts.app :title="__('nav.reports')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('nav.reports') }}</h1>
            <p class="text-sm capitalize text-muted">{{ Format::month($from.'-01') }} – {{ Format::month($to.'-01') }}</p>
        </div>
        <div class="flex flex-wrap items-end gap-2">
            <form method="GET" class="flex flex-wrap items-end gap-2">
                <label class="text-xs text-muted">{{ __('common.from') }}<input type="month" name="from" value="{{ $from }}" class="mt-1 block h-9 rounded-[10px] border border-line bg-surface px-2 text-sm text-fg"></label>
                <label class="text-xs text-muted">{{ __('common.to') }}<input type="month" name="to" value="{{ $to }}" class="mt-1 block h-9 rounded-[10px] border border-line bg-surface px-2 text-sm text-fg"></label>
                <x-button size="sm" variant="secondary">{{ __('common.apply') }}</x-button>
            </form>
            @if (feature_enabled('exports'))
            <div class="relative" x-data="{ open: false }" x-on:click.outside="open = false">
                <x-button type="button" size="sm" icon="download" x-on:click="open = !open">{{ __('common.export') }}</x-button>
                <div x-show="open" x-cloak class="absolute right-0 z-20 mt-1 w-60 rounded-[12px] border border-line bg-elevated p-1 text-sm shadow-xl">
                    <a class="block rounded-[10px] px-3 py-2 hover:bg-card" href="{{ route('workspace.reports.export', [$workspace, 'xlsx'] + $query) }}">{{ __('reports.export_xlsx') }}</a>
                    <a class="block rounded-[10px] px-3 py-2 hover:bg-card" href="{{ route('workspace.reports.export', [$workspace, 'pdf'] + $query) }}">{{ __('reports.export_pdf') }}</a>
                    <a class="block rounded-[10px] px-3 py-2 hover:bg-card" href="{{ route('workspace.reports.export', [$workspace, 'csv'] + $query) }}">{{ __('reports.export_csv_transactions') }}</a>
                    <a class="block rounded-[10px] px-3 py-2 hover:bg-card" href="{{ route('workspace.reports.export', [$workspace, 'csv', 'type' => 'summary'] + $query) }}">{{ __('reports.export_csv_summary') }}</a>
                </div>
            </div>
            @endif
        </div>
    </x-slot:header>

    {{-- Totals --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([
            ['actualIncome', __('finance.actual_income'), 'income', 'plannedIncome'],
            ['actualExpenses', __('finance.actual_expenses'), 'expense', 'plannedExpenses'],
            ['actualSavings', __('finance.actual_savings'), 'plain', 'plannedSavings'],
            ['actualResult', __('reports.actual_result'), 'balance', 'plannedResult'],
        ] as [$key, $label, $kind, $plannedKey])
            <x-card>
                <p class="text-xs text-muted">{{ $label }}</p>
                <x-amount :value="$t[$key]" :currency="$cur" :kind="$kind" size="lg" :show-label="$kind === 'balance'" />
                <p class="amount mt-1 text-xs text-muted">{{ __('finance.planned') }} {{ Format::money($t[$plannedKey], $cur) }}</p>
                @if ($p)
                    <p class="amount text-xs text-muted">{{ __('reports.last_year') }} {{ Format::money($p[$key], $cur) }}</p>
                @endif
            </x-card>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <x-card :title="__('reports.income_expenses')" class="lg:col-span-2">
            <div class="h-64"><canvas data-chart='@json($flowChart)' role="img" aria-label="{{ __('reports.flow_aria') }}"></canvas></div>
        </x-card>
        <x-card :title="__('reports.by_category')">
            @if ($report['categories']->isEmpty())
                <p class="text-sm text-muted">{{ __('reports.no_data') }}</p>
            @else
                <div class="h-44"><canvas data-chart='@json($categoryChart)' role="img" aria-label="{{ __('reports.category_aria') }}"></canvas></div>
                <ul class="mt-4 space-y-2 text-sm">
                    @foreach ($report['categories'] as $c)
                        <li class="flex items-center justify-between gap-2">
                            <span class="min-w-0 flex-1 truncate">{{ $c->label }}</span>
                            @php($ms = $report['monthlyStatus'][$c->key] ?? null)
                            <span class="flex shrink-0 items-center gap-2"><span class="amount">{{ Format::money($c->actual, $cur) }}</span><x-status-badge :status="$ms['status'] ?? $c->status" data-category-status="{{ $c->key }}" /></span>
                        </li>
                        @if (! empty($ms['months']))
                            <li class="-mt-1 text-right text-xs text-muted">{{ __('reports.status_months', ['months' => collect($ms['months'])->map(fn ($m) => Format::month($m.'-01', true))->join(', ')]) }}</li>
                        @endif
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <x-card :title="__('reports.cumulative')" class="lg:col-span-2">
            <div class="h-64"><canvas data-chart='@json($balanceChart)' role="img" aria-label="{{ __('dashboard.timeline_aria') }}"></canvas></div>
        </x-card>
        <div class="space-y-6">
            <x-card :title="__('planner.nws_title')" :subtitle="__('planner.nws_help')" data-testid="nws-card">
                <p class="mb-3 text-sm"><span class="text-muted">{{ __('planner.savings_rate') }}</span> <strong>{{ Format::percent($report['savingsRate']['planned']) }} / {{ Format::percent($report['savingsRate']['actual']) }}</strong></p>
                <ul class="space-y-2 text-sm">
                    @foreach ($report['nws'] as $bucket => $v)
                        <li>
                            <div class="flex justify-between"><span>{{ __('planner.'.$bucket) }}</span><span class="amount">{{ Format::percent($v['planned']) }} / <strong>{{ Format::percent($v['actual']) }}</strong></span></div>
                            <div class="relative mt-1 h-2 rounded-full bg-elevated">
                                <div class="progress-fill h-full rounded-full {{ $bucket === 'savings' ? 'bg-mint' : ($bucket === 'needs' ? 'bg-accent' : 'bg-warning') }}" style="--pct: {{ min(100, (int) ($v['actual'] ?? 0)) }}%"></div>
                                <span class="absolute top-[-3px] h-3.5 w-0.5 bg-fg/70" style="left: {{ $v['guide'] }}%" title="{{ __('planner.guide', ['pct' => $v['guide']]) }}"></span>
                            </div>
                            <p class="text-[11px] text-muted">{{ __('planner.guide', ['pct' => $v['guide']]) }}</p>
                        </li>
                    @endforeach
                </ul>
            </x-card>
            <x-card :title="__('reports.by_member')">
                @forelse ($report['members'] as $m)
                    <div class="mb-2 flex items-center justify-between text-sm">
                        <span>{{ $m['member'] }}</span>
                        <span class="amount">{{ Format::money($m['expenses'], $cur) }}</span>
                    </div>
                @empty
                    <p class="text-sm text-muted">{{ __('reports.no_data') }}</p>
                @endforelse
            </x-card>
            <x-card :title="__('reports.savings_progress')">
                @forelse ($report['goals'] as $g)
                    <div class="mb-3">
                        <div class="flex justify-between text-sm"><span class="truncate">{{ $g['goal']->name }}</span><span class="amount text-xs text-muted">{{ Format::percent($g['math']['progress_pct']) }}</span></div>
                        <x-progress class="mt-1" :pct="$g['math']['progress_pct']" :label="$g['goal']->name" />
                    </div>
                @empty
                    <p class="text-sm text-muted">{{ __('dashboard.no_goals') }}</p>
                @endforelse
            </x-card>
        </div>
    </div>

    {{-- Monthly table --}}
    <x-card :title="__('reports.monthly')" class="mt-6" padding="p-0">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-sm">
                <thead class="text-left text-xs text-muted">
                    <tr>
                        <th class="px-4 py-2">{{ __('reports.columns.month') }}</th>
                        <th class="px-2 py-2 text-right">{{ __('finance.planned_income') }}</th>
                        <th class="px-2 py-2 text-right">{{ __('finance.actual_income') }}</th>
                        <th class="px-2 py-2 text-right">{{ __('finance.planned_expenses') }}</th>
                        <th class="px-2 py-2 text-right">{{ __('finance.actual_expenses') }}</th>
                        <th class="px-2 py-2 text-right">{{ __('planning.savings') }}</th>
                        <th class="px-2 py-2 text-right" title="{{ __('finance.debts_hint') }}">{{ __('finance.debts') }}</th>
                        <th class="px-2 py-2 text-right">{{ __('reports.actual_result') }}</th>
                        <th class="px-2 py-2 text-right">{{ __('finance.planned_balance') }}</th>
                        <th class="px-4 py-2 text-right">{{ __('finance.actual_balance') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($report['rows'] as $r)
                        <tr>
                            <td class="px-4 py-2 capitalize">{{ Format::month($r->month.'-01', true) }}</td>
                            <td class="amount px-2 py-2 text-right text-muted">{{ Format::number($r->plannedIncome) }}</td>
                            <td class="amount px-2 py-2 text-right">{{ Format::number($r->actualIncome) }}</td>
                            <td class="amount px-2 py-2 text-right text-muted">{{ Format::number($r->plannedExpenses) }}</td>
                            <td class="amount px-2 py-2 text-right">{{ Format::number($r->actualExpenses) }}</td>
                            <td class="amount px-2 py-2 text-right">{{ Format::number($r->actualSavings) }}</td>
                            <td class="amount px-2 py-2 text-right text-muted">{{ $r->debtFlows !== '0.00' ? Format::number($r->debtFlows) : '' }}</td>
                            <td class="amount px-2 py-2 text-right {{ str_starts_with($r->actualResult, '-') ? 'text-danger' : '' }}">{{ Format::number($r->actualResult) }}</td>
                            <td class="amount px-2 py-2 text-right text-muted">{{ Format::number($r->plannedClosing) }}</td>
                            <td class="amount px-4 py-2 text-right font-semibold {{ str_starts_with($r->actualClosing, '-') ? 'text-danger' : '' }}">{{ Format::number($r->actualClosing) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t-2 border-line font-semibold">
                    <tr>
                        <td class="px-4 py-2">{{ __('planning.total') }}</td>
                        <td class="amount px-2 py-2 text-right">{{ Format::number($t['plannedIncome']) }}</td>
                        <td class="amount px-2 py-2 text-right">{{ Format::number($t['actualIncome']) }}</td>
                        <td class="amount px-2 py-2 text-right">{{ Format::number($t['plannedExpenses']) }}</td>
                        <td class="amount px-2 py-2 text-right">{{ Format::number($t['actualExpenses']) }}</td>
                        <td class="amount px-2 py-2 text-right">{{ Format::number($t['actualSavings']) }}</td>
                        <td class="amount px-2 py-2 text-right">{{ $t['debtFlows'] !== '0.00' ? Format::number($t['debtFlows']) : '' }}</td>
                        <td class="amount px-2 py-2 text-right">{{ Format::number($t['actualResult']) }}</td>
                        <td class="amount px-2 py-2 text-right">{{ Format::number($t['plannedClosing']) }}</td>
                        <td class="amount px-4 py-2 text-right">{{ Format::number($t['actualClosing']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="px-4 py-2 text-xs text-muted sm:px-5">{{ __("reports.actual_so_far") }}</p>
    </x-card>
</x-layouts.app>
