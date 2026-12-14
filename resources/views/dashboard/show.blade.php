@php
    use App\Modules\Shared\Support\Format;
    use App\Modules\Engine\Support\Months;
    $cur = $workspace->currency;
    $headline = $isSingleMonth ? $focus->headlineClosing() : ($to < $currentMonth ? $totals['actualClosing'] : $totals['projectedClosing']);
    $headlineNegative = str_starts_with($headline, '-');
    $monthResult = $isSingleMonth ? ($focus->isPast() ? $focus->actualResult : $focus->projectedResult) : $totals['actualResult'];
    $remainingBudget = \Brick\Math\BigDecimal::of($totals['plannedExpenses'])->minus($totals['actualExpenses']);
    $gap = \Brick\Math\BigDecimal::of($variance['gap']);
    $periodLabel = match ($period) {
        'year' => substr($from, 0, 4),
        'custom' => Format::month($from.'-01', true).' – '.Format::month($to.'-01', true),
        default => Format::month($from.'-01'),
    };
@endphp
<x-layouts.app :title="__('nav.overview')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('nav.overview') }}</h1>
            <p class="text-sm capitalize text-muted">{{ $periodLabel }}
                @if ($isSingleMonth)
                    · <span class="normal-case">{{ $focus->isPast() ? __('dashboard.actual_results') : ($focus->isCurrent() ? __('dashboard.in_progress') : __('dashboard.projection')) }}</span>
                @endif
            </p>
        </div>
        {{-- Period picker --}}
        <div class="flex flex-wrap items-center gap-2" x-data="{ custom: @js($period === 'custom') }">
            @if ($period === 'month')
                <x-month-switcher :month="\Carbon\CarbonImmutable::parse($from.'-01')" route="workspace.dashboard" :params="[$workspace]" />
            @endif
            <nav class="inline-flex rounded-lg border border-line bg-card p-1 text-sm shadow-paper" aria-label="{{ __('common.period') }}">
                <a href="{{ route('workspace.dashboard', $workspace) }}" class="inline-flex min-h-11 items-center rounded-md px-3 sm:min-h-9 {{ $period === 'month' ? 'bg-accent font-semibold text-accent-contrast' : 'text-muted hover:text-fg' }}">{{ __('dashboard.period_month') }}</a>
                <a href="{{ route('workspace.dashboard', [$workspace, 'period' => 'year', 'year' => substr($to, 0, 4)]) }}" class="inline-flex min-h-11 items-center rounded-md px-3 sm:min-h-9 {{ $period === 'year' ? 'bg-accent font-semibold text-accent-contrast' : 'text-muted hover:text-fg' }}">{{ __('dashboard.period_year') }}</a>
                <button type="button" x-on:click="custom = !custom" class="inline-flex min-h-11 items-center rounded-md px-3 sm:min-h-9 {{ $period === 'custom' ? 'bg-accent font-semibold text-accent-contrast' : 'text-muted hover:text-fg' }}">{{ __('dashboard.period_custom') }}</button>
            </nav>
            <form method="GET" x-show="custom" x-cloak class="flex flex-wrap items-end gap-2">
                <input type="hidden" name="period" value="custom">
                <label class="text-xs text-muted">{{ __('common.from') }}<input type="month" name="from" value="{{ $from }}" min="{{ $startMonth }}" class="mt-1 block h-9 rounded-md border border-line bg-surface px-2 text-sm text-fg"></label>
                <label class="text-xs text-muted">{{ __('common.to') }}<input type="month" name="to" value="{{ $to }}" min="{{ $startMonth }}" class="mt-1 block h-9 rounded-md border border-line bg-surface px-2 text-sm text-fg"></label>
                <x-button size="sm">{{ __('common.apply') }}</x-button>
            </form>
        </div>
    </x-slot:header>

    @if ($isEmpty)
        <x-card class="mb-6 border-accent/40">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                <div class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-marker/40 text-ink"><x-icon name="calendar" class="size-6" /></div>
                <div class="flex-1">
                    <h2 class="font-display text-xl font-semibold">{{ __('dashboard.onboarding.card_title') }}</h2>
                    <p class="text-sm text-muted">{{ __('dashboard.onboarding.card_text') }}</p>
                </div>
                @can('editPlan', $workspace)
                    <x-button :href="route('workspace.onboarding', $workspace)" size="lg">{{ __('dashboard.onboarding.start') }}</x-button>
                @endcan
            </div>
        </x-card>
    @endif

    {{-- Overall warnings: the most important one, the others collapsed. --}}
    @if (! empty($warnings))
        @php
            $warningText = fn ($w) => __('dashboard.warning.'.$w['code'], [
                // A balance or a gap keeps its sign; a deficit amount is shown positive.
                'amount' => isset($w['params']['amount']) ? Format::money(in_array($w['code'], ['first_deficit', 'gap'], true) ? $w['params']['amount'] : ltrim($w['params']['amount'], '-'), $cur, $w['code'] === 'gap') : '',
                'month' => isset($w['params']['month']) ? Format::month($w['params']['month'].'-01') : '',
                'basis' => isset($w['params']['basis']) ? __('dashboard.'.$w['params']['basis'].'_vs_plan') : '',
            ]);
        @endphp
        <div class="mb-6 space-y-2" role="region" aria-label="{{ __('dashboard.warnings') }}" data-testid="warnings">
            <p class="flex items-start gap-2 rounded-lg border border-warning/30 bg-warning/10 px-3 py-2 text-sm" data-warning="{{ $warnings[0]['code'] }}">
                <x-icon name="alert" class="mt-0.5 size-4 shrink-0 text-warning" />
                <span>{{ $warningText($warnings[0]) }}</span>
            </p>
            @if (count($warnings) > 1)
                <details class="rounded-lg border border-line px-3 py-2 text-sm">
                    <summary class="cursor-pointer text-muted">{{ trans_choice('dashboard.more_alerts', count($warnings) - 1, ['count' => count($warnings) - 1]) }}</summary>
                    <ul class="mt-2 space-y-1.5">
                        @foreach (array_slice($warnings, 1) as $w)
                            <li class="flex items-start gap-2" data-warning="{{ $w['code'] }}"><x-icon name="alert" class="mt-0.5 size-4 shrink-0 text-warning" /> {{ $warningText($w) }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </div>
    @endif

    @foreach (\App\Modules\Workspaces\Models\Invitation::query()->pendingFor(auth()->user())->with(['workspace:id,name', 'inviter:id,name'])->get() as $inv)
        @continue(! $inv->workspace)
        <div class="mb-4 flex flex-wrap items-center gap-3 rounded-lg border border-accent/40 bg-accent/10 px-4 py-3 text-sm" data-testid="my-invitation">
            <x-icon name="users" class="size-5 shrink-0 text-accent" />
            <p class="min-w-0 flex-1">{{ $inv->inviter ? __('workspaces.invitations.page_heading_by', ['inviter' => $inv->inviter->name, 'name' => $inv->workspace->name]) : __('workspaces.invitations.page_heading', ['name' => $inv->workspace->name]) }}</p>
            <form method="POST" action="{{ route('invitations.accept-mine', $inv->public_id) }}">@csrf <x-button size="sm">{{ __('workspaces.invitations.accept') }}</x-button></form>
        </div>
    @endforeach
    {{-- The guide, announced once to everyone (new accounts and existing ones). --}}
    <div x-data="{ hidden: localStorage.getItem('guideCard') === '1' }" x-show="! hidden" x-cloak class="mb-6 flex items-center gap-3 rounded-lg border border-dashed border-line-strong px-4 py-2 text-sm" data-testid="guide-card">
        <x-icon name="book" class="size-5 shrink-0 text-accent" />
        <a href="{{ route('guide') }}" class="min-w-0 flex-1 hover:underline" x-on:click="localStorage.setItem('guideCard', '1')"><strong>{{ __('guide.title') }}</strong> · {{ __('guide.card') }}</a>
        <button type="button" x-on:click="localStorage.setItem('guideCard', '1'); hidden = true" class="flex size-11 shrink-0 items-center justify-center rounded-full text-muted hover:bg-elevated" aria-label="{{ __('common.close') }}"><x-icon name="x" class="size-4" /></button>
    </div>
    @include('ledger.partials.due')

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
        {{-- Where do I stand --}}
        <x-card padding="p-5 sm:p-7">
            <p class="eyebrow">{{ $isSingleMonth && ! $focus->isPast() ? __('dashboard.projected_end', ['month' => Format::month($to.'-01')]) : __('dashboard.balance_end', ['month' => Format::month($to.'-01')]) }}</p>
            <x-amount :value="$headline" :currency="$cur" size="xl" class="mt-2"
                :label="$headlineNegative ? ($isSingleMonth && $focus->isPast() ? __('finance.actual_negative') : __('finance.accumulated_deficit')) : __('finance.available_surplus')" />
            <div class="dash-ledger mt-7 grid grid-cols-2 border-y border-line sm:grid-cols-4">
                <div><p class="text-xs text-muted">{{ __('finance.planned_income') }}</p><p class="amount font-semibold">{{ Format::money($totals['plannedIncome'], $cur) }}</p></div>
                <div><p class="text-xs text-muted">{{ __('finance.actual_income') }}</p><p class="amount font-semibold text-accent">{{ Format::money($totals['actualIncome'], $cur) }}</p></div>
                <div><p class="text-xs text-muted">{{ __('finance.planned_expenses') }}</p><p class="amount font-semibold">{{ Format::money($totals['plannedExpenses'], $cur) }}</p></div>
                <div><p class="text-xs text-muted">{{ __('finance.actual_expenses') }}</p><p class="amount font-semibold">{{ Format::money($totals['actualExpenses'], $cur) }}</p></div>
                <div><p class="text-xs text-muted">{{ $isSingleMonth ? __('finance.monthly_result') : __('dashboard.period_result') }}</p><x-amount :value="$monthResult" :currency="$cur" size="sm" /></div>
                <div><p class="text-xs text-muted">{{ __('dashboard.remaining_budget') }}</p><x-amount :value="(string) $remainingBudget" :currency="$cur" size="sm" :label="$remainingBudget->isNegative() ? __('dashboard.over_budget') : __('finance.remaining')" /></div>
                <div><p class="text-xs text-muted">{{ __('planning.savings') }}</p><p class="amount font-semibold">{{ Format::money($totals['actualSavings'], $cur) }} <span class="text-xs font-normal text-muted">/ {{ Format::money($totals['plannedSavings'], $cur) }}</span></p></div>
                <div><p class="text-xs text-muted">{{ __('finance.still_expected') }}</p><p class="amount font-semibold">{{ Format::money($isSingleMonth ? $focus->stillExpectedIncome : '0', $cur) }}</p></div>
            </div>

            {{-- Balance timeline --}}
            <div class="mt-7">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-[15px] font-semibold text-ink">{{ __('dashboard.timeline') }}</h2>
                    <p class="text-xs text-muted">{{ __('dashboard.timeline_legend') }}</p>
                </div>
                <div class="h-64"><canvas data-chart='@json($chart)' role="img" aria-label="{{ __('dashboard.timeline_aria') }}"></canvas></div>
                <details class="mt-3 text-sm">
                    <summary class="cursor-pointer font-medium text-accent hover:underline">{{ __('dashboard.explain_months') }}</summary>
                    <ul class="mt-2 space-y-1.5">
                        @foreach ($narrative as $n)
                            <li class="flex gap-2"><span class="w-2 shrink-0 {{ str_starts_with($n['row']->headlineClosing(), '-') ? 'text-danger' : 'text-accent' }}">•</span><span>{{ $n['text'] }}</span></li>
                        @endforeach
                    </ul>
                </details>
            </div>
        </x-card>

            <div class="grid items-start gap-6 md:grid-cols-2">
        {{-- Expected income --}}
        <x-card :title="__('dashboard.expected_income')">
            @forelse ($expectedIncome as $entry)
                <div class="mb-3 flex items-center justify-between gap-2 text-sm">
                    <div class="min-w-0">
                        <p class="truncate font-medium">{{ $entry->incomeSource?->name }}</p>
                        <p class="text-xs text-muted">{{ $entry->expected_date ? Format::date($entry->expected_date) : Format::month($entry->month) }} · <span class="amount">{{ Format::money($entry->amount, $cur) }}</span></p>
                    </div>
                    @include('ledger.partials.receive-button', ['entry' => $entry])
                </div>
            @empty
                <p class="text-sm text-muted">{{ __('dashboard.no_expected_income') }}</p>
            @endforelse
        </x-card>

        {{-- Goals --}}
        @if (feature_enabled('goals'))
        <x-card :title="__('nav.goals')">
            @forelse ($goals as $g)
                <div class="mb-4">
                    <div class="flex items-center justify-between text-sm"><span class="truncate font-medium">{{ $g['goal']->name }}</span><span class="amount text-xs text-muted">{{ Format::percent($g['math']['progress_pct']) }}</span></div>
                    <x-progress class="mt-1.5" :pct="$g['math']['progress_pct']" status="normal" :label="$g['goal']->name" />
                    <p class="amount mt-1 text-xs text-muted">{{ Format::money($g['math']['saved'], $cur) }} / {{ Format::money($g['math']['target'], $cur) }}
                        @if ($g['math']['eta_month']) · {{ __('goals.eta', ['month' => Format::month($g['math']['eta_month'].'-01')]) }} @endif</p>
                </div>
            @empty
                <p class="text-sm text-muted">{{ __('dashboard.no_goals') }}</p>
            @endforelse
            @if (Route::has('workspace.goals'))
                <a href="{{ route('workspace.goals', $workspace) }}" class="mt-1 inline-flex items-center gap-1 text-sm font-medium text-accent hover:underline">{{ __('dashboard.see_goals') }}</a>
            @endif
        </x-card>
        @endif

        {{-- Net worth: one figure, the detail is on its own page --}}
        @if ($netWorth)
        <a href="{{ route('workspace.wealth', $workspace) }}" class="block rounded-xl border border-line bg-card p-5 shadow-paper transition hover:-translate-y-0.5 hover:border-line-strong" data-testid="dashboard-net-worth">
            <p class="text-xs text-muted">{{ __('wealth.dashboard') }}</p>
            <p class="amount mt-1 font-display text-2xl font-semibold">{{ Format::money($netWorth['net'], $cur) }}</p>
        </a>
        @endif

        {{-- Debts between people (only when some are open) --}}
        @if ($debts)
        <x-card :title="__('debts.dashboard_title')" data-testid="dashboard-debts">
            <dl class="mb-3 grid grid-cols-2 gap-3 text-sm">
                <div><dt class="text-xs text-muted">{{ __('debts.totals.i_owe') }}</dt><dd class="amount font-semibold {{ $debts['totals']['i_owe'] !== '0.00' ? 'text-danger' : '' }}">{{ Format::money($debts['totals']['i_owe'], $cur) }}</dd></div>
                <div><dt class="text-xs text-muted">{{ __('debts.totals.owed_to_me') }}</dt><dd class="amount font-semibold {{ $debts['totals']['owed_to_me'] !== '0.00' ? 'text-accent' : '' }}">{{ Format::money($debts['totals']['owed_to_me'], $cur) }}</dd></div>
            </dl>
            @foreach ($debts['next'] as $s)
                <div class="mb-2 flex items-center justify-between gap-2 text-sm">
                    <span class="min-w-0 truncate">{{ __('debts.directions.'.$s['debt']->direction) }} · {{ $s['debt']->person_name }}</span>
                    <span class="amount shrink-0 text-xs {{ $s['overdue'] ? 'text-danger' : 'text-muted' }}">{{ Format::money($s['remaining'], $cur) }}@if ($s['overdue']) · {{ trans_choice('debts.overdue_days', $s['days_overdue'], ['count' => $s['days_overdue']]) }}@elseif ($s['debt']->due_date) · {{ Format::date($s['debt']->due_date) }}@endif</span>
                </div>
            @endforeach
            <a href="{{ route('workspace.debts', $workspace) }}" class="mt-1 inline-flex items-center gap-1 text-sm font-medium text-accent hover:underline">{{ __('debts.see_all') }}</a>
        </x-card>
        @endif

            </div>

        {{-- Recent activity --}}
        <x-card :title="__('dashboard.recent_activity')">
            @forelse ($recent as $tx)
                <div class="mb-2.5 flex items-center gap-3 text-sm">
                    @if ($tx->type === 'income')
                        <span class="flex size-7 shrink-0 items-center justify-center rounded-md bg-accent/10 text-accent"><x-icon name="income" class="size-4" /></span>
                    @else
                        <x-category-dot :category="$tx->category" size="size-7" />
                    @endif
                    <span class="min-w-0 flex-1 truncate">{{ $tx->description ?: ($tx->merchant ?: ($tx->category?->name ?? __('planning.uncategorized'))) }}</span>
                    <span class="amount {{ $tx->type === 'income' ? 'text-accent' : '' }}">{{ $tx->type === 'income' ? '+' : '−' }}{{ Format::money($tx->amount, $cur) }}</span>
                </div>
            @empty
                <p class="text-sm text-muted">{{ __('dashboard.no_activity') }}</p>
            @endforelse
            @if ($changes->isNotEmpty())
                <h3 class="eyebrow mb-2 mt-5">{{ __('dashboard.important_changes') }}</h3>
                @foreach ($changes as $change)
                    <p class="mb-1 text-xs text-muted" data-plan-change>{{ __($change['line'] !== '' ? 'dashboard.plan_changed_line' : 'dashboard.plan_changed', ['name' => $change['rev']->author?->name ?? __('planning.system'), 'month' => Format::month($change['rev']->month), 'line' => $change['line']]) }}@if ($change['count'] > 1) <span class="rounded-full bg-elevated px-1.5">{{ __('activity.times', ['count' => $change['count']]) }}</span>@endif</p>
                @endforeach
            @endif
            <a href="{{ route('workspace.transactions', $workspace) }}" class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-accent hover:underline">{{ __('dashboard.see_transactions') }}</a>
        </x-card>
        </div>

        <div class="space-y-6">
            {{-- Financial health --}}
            <x-card :title="__('dashboard.health')">
                <dl class="space-y-2 text-sm">
                    <p class="text-xs capitalize text-muted">{{ Format::month($healthRow->month.'-01') }}</p>
                    @php($status = \App\Modules\Insights\Services\PlanStatus::headline($healthRow))
                    {{-- Headline: where the month is heading; the plan is secondary, explained on demand. --}}
                    <div class="flex items-baseline justify-between font-semibold"><dt>{{ $status['basis'] === 'actual' ? __('dashboard.actual_month_end') : __('dashboard.projected_month_end') }}</dt><dd><x-amount :value="$status['basis'] === 'actual' ? $healthRow->actualClosing : $healthRow->projectedClosing" :currency="$cur" :show-label="false" /></dd></div>
                    <p class="text-xs text-muted">{{ $status['basis'] === 'actual' ? __('planning.closing_hint_past') : __('planning.projected_closing_hint') }}</p>
                    <div class="relative flex items-center justify-between text-xs" x-data="{ tip: false }" data-testid="planned-closing">
                        <dt class="text-muted">{{ __('dashboard.planned_month_end') }}
                            <button type="button" class="ml-0.5 inline-flex size-6 items-center justify-center rounded-full align-middle hover:bg-elevated" x-on:click="tip = ! tip" x-bind:aria-expanded="tip" aria-label="{{ __('planning.planned_closing_what') }}"><x-icon name="info" class="size-4" /></button>
                        </dt>
                        <dd><x-amount :value="$healthRow->plannedClosing" :currency="$cur" size="sm" :show-label="false" /></dd>
                        <span x-show="tip" x-cloak role="tooltip" class="absolute left-0 top-full z-20 mt-1 w-64 rounded-lg border border-line bg-elevated p-3 text-xs text-fg shadow-lg">{{ __('planning.planned_closing_tooltip') }}</span>
                    </div>
                    <div class="flex justify-between border-t border-line pt-2" data-testid="plan-status" data-status="{{ $status['status'] }}">
                        <dt class="text-muted">{{ $status['basis'] === 'actual' ? __('dashboard.actual_vs_plan') : __('dashboard.projected_vs_plan') }}</dt>
                        <dd><x-amount :value="$status['diff']" :currency="$cur" size="sm" :label="__('dashboard.status.'.$status['status'])" /></dd>
                    </div>
                    @if ($status['basis'] === 'projected')
                        <div class="flex justify-between text-xs"><dt class="text-muted">{{ __('dashboard.so_far_vs_plan') }}<span class="block">{{ __('dashboard.so_far_hint') }}</span></dt><dd class="shrink-0"><x-amount :value="$variance['gap']" :currency="$cur" size="sm" :show-label="false" /></dd></div>
                    @endif
                </dl>
                @if (! $gap->isZero())
                    <h3 class="eyebrow mt-5">{{ $status['basis'] === 'projected' ? __('dashboard.why_so_far') : __('dashboard.why') }}</h3>
                    <ul class="mt-2 space-y-1.5 text-sm">
                        @foreach (\App\Modules\Engine\VarianceBreakdown::displayItems($variance, $cur) as $item)
                            <li class="flex justify-between gap-2" data-variance-item="{{ $item['type'] }}"><span>{{ match ($item['type']) {
                                'overspent' => __('dashboard.variance.overspent', ['category' => $item['label']]),
                                'underspent' => __('dashboard.variance.underspent', ['category' => $item['label']]),
                                default => __('dashboard.variance.'.$item['type']),
                            } }}</span><x-amount :value="$item['amount']" :currency="$cur" size="sm" :show-label="false" class="shrink-0" /></li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-xs text-muted">{{ __('dashboard.variance_hint') }}</p>
                @endif
            </x-card>

            {{-- Financial plan: savings rate, emergency fund, goals behind, big bills ahead --}}
            <x-card :title="__('planner.title')" data-testid="planner-card">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-2"><dt class="text-muted">{{ __('planner.savings_rate') }}</dt>
                        <dd class="text-right" data-testid="savings-rate">{{ __('planner.rate_value', ['planned' => $planner['rate']['planned'] !== null ? Format::percent($planner['rate']['planned']) : '—', 'actual' => $planner['rate']['actual'] !== null ? Format::percent($planner['rate']['actual']) : '—']) }}</dd></div>
                    @if ($planner['emergency'])
                        <div class="flex justify-between gap-2" data-testid="emergency-coverage"><dt class="text-muted">{{ $planner['emergency']['goal']->name }}</dt>
                            <dd class="text-right">{{ $planner['emergency']['months'] !== null ? __('planner.covers_months', ['months' => str_replace('.', app()->getLocale() === 'fr' ? ',' : '.', $planner['emergency']['months']), 'target' => $planner['emergency']['target_months']]) : '—' }}</dd></div>
                    @endif
                </dl>
                <p class="mt-2 text-xs text-muted">{{ __('planner.rate_hint') }}</p>
                @foreach (array_slice($planner['behind'], 0, 3) as $b)
                    <p class="mt-2 flex items-start gap-2 text-sm text-warning" data-testid="goal-behind"><x-icon name="alert" class="mt-0.5 size-4" /> {{ __('planner.goal_behind', ['goal' => $b['goal']->name, 'missing' => Format::money($b['missing'], $cur)]) }}</p>
                @endforeach
                @foreach ($planner['sinking'] as $f)
                    <p class="mt-2 flex items-start gap-2 text-sm text-warning" data-testid="sinking-alert"><x-icon name="clock" class="mt-0.5 size-4" /> {{ __('planner.bill_soon', ['name' => $f['category']->name, 'amount' => Format::money($f['annual'], $cur), 'month' => Format::month($f['due'].'-01'), 'reserve' => Format::money($f['actual_reserve'] ?? $f['reserve'], $cur)]) }}</p>
                @endforeach
            </x-card>

            {{-- Budget status --}}
            <x-card :title="__('dashboard.budget_status')">
                @php([$okCount, $warnCount, $overCount] = [$statusCounts['normal'] + $statusCounts['full'], $statusCounts['warning'], $statusCounts['exceeded'] + $statusCounts['unplanned']])
                @php($allCount = max(1, $okCount + $warnCount + $overCount))
                <div class="flex h-2 overflow-hidden rounded-full bg-elevated" aria-hidden="true">
                    <span class="progress-fill bg-accent" style="width: {{ $okCount / $allCount * 100 }}%"></span>
                    <span class="progress-fill bg-warning" style="width: {{ $warnCount / $allCount * 100 }}%"></span>
                    <span class="progress-fill bg-danger" style="width: {{ $overCount / $allCount * 100 }}%"></span>
                </div>
                <dl class="mt-3 grid grid-cols-3 gap-2 text-xs">
                    <div><dt class="sr-only">{{ __('dashboard.within_budget') }}</dt><dd><span class="amount block font-display text-2xl font-semibold text-accent">{{ $okCount }}</span><span class="text-muted">{{ __('dashboard.within_budget') }}</span></dd></div>
                    <div><dt class="sr-only">{{ __('dashboard.approaching') }}</dt><dd><span class="amount block font-display text-2xl font-semibold text-warning">{{ $warnCount }}</span><span class="text-muted">{{ __('dashboard.approaching') }}</span></dd></div>
                    <div><dt class="sr-only">{{ __('dashboard.exceeding') }}</dt><dd><span class="amount block font-display text-2xl font-semibold {{ $overCount ? 'text-danger' : 'text-muted' }}">{{ $overCount }}</span><span class="text-muted">{{ __('dashboard.exceeding') }}</span></dd></div>
                </dl>
                @if ($alerts->isNotEmpty())
                    <ul class="mt-5 space-y-4 border-t border-line pt-4">
                        @foreach ($alerts->take(5) as $a)
                            <li>
                                <div class="flex items-center justify-between gap-2 text-sm">
                                    <span class="flex min-w-0 items-center gap-2"><x-category-dot :category="$categories[(int) $a->key] ?? null" size="size-6" /><span class="truncate">{{ $a->label }}</span></span>
                                    <x-status-badge :status="$a->status" />
                                </div>
                                <x-progress class="mt-1.5" :pct="$a->usedPct ?? 100" :status="$a->status" :label="$a->label" />
                                <p class="amount mt-1 text-xs text-muted">{{ Format::money($a->actual, $cur) }} / {{ Format::money($a->planned, $cur) }} @if ($a->usedPct) · {{ Format::percent($a->usedPct) }} @endif</p>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <a href="{{ route('workspace.planning', [$workspace, 'month' => $to]) }}" class="mt-5 inline-flex items-center gap-1 text-sm font-medium text-accent hover:underline">{{ __('dashboard.see_budget') }}</a>
            </x-card>


        </div>
    </div>
</x-layouts.app>
