@php
    use App\Modules\Shared\Support\Format;
    $cur = $workspace->currency;
    $ym = $month->format('Y-m');
    $prevYm = $month->subMonth()->format('Y-m');
    $closing = $row->isPast() ? $row->actualClosing : $row->projectedClosing;
    $closingNegative = str_starts_with($closing, '-');
@endphp
<x-layouts.app :title="__('nav.planning')" :workspace="$workspace">
    <x-slot:header>
        @include('planning.partials.header', ['view' => 'monthly'])
    </x-slot:header>
    @include('planning.partials.readonly')
    @if ($canEdit)
        <div class="mb-4 flex flex-wrap gap-2">
            <x-button type="button" x-data x-on:click="$dispatch('open-sheet', 'add-line')" data-testid="add-line-button">{{ __('planning.add_line') }}</x-button>
            <x-button variant="secondary" icon="list" :href="route('workspace.planning.catalogue', [$workspace, 'month' => $month->format('Y-m')])">{{ __('planning.add_lines_catalogue') }}</x-button>
        </div>
        @php $left = \Brick\Math\BigDecimal::of($leftToAssign); @endphp
        @if (! $left->isZero() && $row->plannedIncome !== '0.00')
            <div class="mb-4 rounded-[12px] border px-4 py-3 text-sm {{ $left->isNegative() ? 'border-danger/40 bg-danger/10' : 'border-accent/40 bg-accent/10' }}" data-testid="left-to-assign">
                <p class="font-semibold">{{ $left->isNegative() ? __('planner.over_assigned', ['amount' => Format::money((string) $left->abs(), $cur)]) : __('planner.left_to_assign', ['amount' => Format::money($leftToAssign, $cur)]) }}</p>
                <p class="text-xs text-muted">{{ __('planner.left_to_assign_help', ['currency_name' => currency_name($cur)]) }}</p>
                @if ($left->isPositive() && $goals->isNotEmpty())
                    <form method="POST" action="{{ route('workspace.planning.assign', $workspace) }}" class="mt-2 grid gap-2 sm:flex sm:items-end">
                        @csrf
                        <input type="hidden" name="month" value="{{ $ym }}">
                        <x-select name="goal" id="assign_goal" :label="__('ledger.save_part_goal')" :options="$goals->sortByDesc(fn ($g) => $g->type === 'emergency')->mapWithKeys(fn ($g) => [$g->public_id => $g->name])->all()" class="min-w-0 flex-1" />
                        <x-button size="sm" icon="piggy">{{ __('planner.send_to_goal') }}</x-button>
                    </form>
                @endif
            </div>
        @endif
        @if ($row->plannedExpenses === '0.00' && $row->plannedIncome === '0.00')
            <p class="mb-4 rounded-[12px] border border-dashed border-line px-4 py-3 text-sm text-muted" data-testid="empty-month">{{ __('planning.empty_month') }}</p>
        @endif
    @endif

    <div x-data="{ edit: { type: '', target: '', name: '', amount: '', note: '', fixed: { mode: 'manual', day: 1, several: false } } }" class="space-y-6">

        {{-- Month summary --}}
        <x-card>
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div>
                    <p class="text-xs text-muted">{{ __('finance.planned_income') }}</p>
                    <x-amount :value="$row->plannedIncome" :currency="$cur" kind="income" size="lg" :show-label="false" />
                </div>
                <div>
                    <p class="text-xs text-muted">{{ __('finance.planned_expenses') }}</p>
                    <x-amount :value="$row->plannedExpenses" :currency="$cur" kind="expense" size="lg" :show-label="false" />
                </div>
                <div>
                    <p class="text-xs text-muted">{{ __('finance.planned_savings') }}</p>
                    <x-amount :value="$row->plannedSavings" :currency="$cur" kind="plain" size="lg" />
                </div>
                <div>
                    <p class="text-xs text-muted">{{ __('planning.planned_result') }}</p>
                    <x-amount :value="$row->plannedResult" :currency="$cur" size="lg" />
                </div>
            </div>
            {{-- One headline (where the month is heading), the plan as a secondary figure with an explanation on demand. --}}
            <div class="mt-4 border-t border-line pt-4" data-testid="month-end">
                <p class="text-xs text-muted">{{ $row->isPast() ? __('finance.closing_balance') : __('planning.projected_closing') }}</p>
                <x-amount :value="$closing" :currency="$cur" size="lg" :label="$closingNegative ? ($row->isPast() ? __('finance.actual_negative') : __('finance.accumulated_deficit')) : null" />
                <p class="text-xs text-muted">{{ $row->isPast() ? __('planning.closing_hint_past') : __('planning.projected_closing_hint') }}</p>
                @if ($row->debtFlows !== '0.00')
                    <p class="mt-1 text-xs text-muted" data-testid="month-debts" title="{{ __('finance.debts_hint') }}">{{ __('finance.debts') }} : <span class="amount">{{ Format::money($row->debtFlows, $cur, signed: true) }}</span></p>
                @endif
                @if ($row->circlePlanned !== '0.00' || $row->circleActual !== '0.00')
                    <p class="mt-1 text-xs text-muted" data-testid="month-circles">{{ __('finance.circles') }} : <span class="amount">{{ Format::money($row->circleActual, $cur, signed: true) }} / {{ Format::money($row->circlePlanned, $cur, signed: true) }}</span></p>
                @endif
                @if ($row->memberPaid !== '0.00')
                    <p class="mt-1 text-xs text-muted" data-testid="month-member-paid">{{ __('finance.member_paid') }} : <span class="amount">{{ Format::money($row->memberPaid, $cur, signed: true) }}</span></p>
                @endif
                @if ($row->scheduledDebt !== '0.00')
                    <p class="mt-1 text-xs text-muted" data-testid="month-debt-planned">{{ __('finance.debt_planned') }} : <span class="amount">{{ Format::money($row->scheduledDebt, $cur, signed: true) }}</span></p>
                @endif
                @if ($row->debtDue !== '0.00' && ! $row->isPast())
                    <p class="mt-1 text-xs text-warning" data-testid="month-debt-due">{{ __('finance.debt_due') }} : <span class="amount">{{ Format::money($row->debtDue, $cur, signed: true) }}</span></p>
                @endif
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                <span class="text-muted">{{ __('finance.opening_balance') }} <x-amount :value="$row->isPast() ? $row->actualOpening : $row->projectedOpening" :currency="$cur" size="sm" :show-label="false" /></span>
                <span class="relative text-muted" x-data="{ tip: false }" data-testid="planned-closing">
                    {{ __('planning.planned_closing') }} <x-amount :value="$row->plannedClosing" :currency="$cur" size="sm" :show-label="false" />
                    <button type="button" class="ml-0.5 inline-flex size-6 items-center justify-center rounded-full align-middle hover:bg-elevated" x-on:click="tip = ! tip" x-bind:aria-expanded="tip" aria-label="{{ __('planning.planned_closing_what') }}"><x-icon name="info" class="size-4" /></button>
                    <span x-show="tip" x-cloak role="tooltip" class="absolute left-0 top-full z-20 mt-1 w-64 rounded-[12px] border border-line bg-elevated p-3 text-xs text-fg shadow-lg">{{ __('planning.planned_closing_tooltip') }}</span>
                </span>
                @if ($isClosed)
                    <span class="inline-flex items-center gap-1 rounded-full bg-elevated px-2 py-0.5 text-xs"><x-icon name="lock" class="size-3.5" /> {{ __('planning.closed') }}</span>
                    @if (feature_enabled('exports'))
                        <a href="{{ route('workspace.reports.month-recap', [$workspace, $ym]) }}" class="inline-flex min-h-8 items-center gap-1 rounded-full px-2 py-0.5 text-xs text-mint hover:underline" title="{{ __('recap.download_hint') }}" data-testid="month-recap-pdf"><x-icon name="download" class="size-3.5" /> {{ __('recap.download') }}</a>
                    @endif
                    @if ($needsReview ?? false)
                        <span class="inline-flex items-center gap-1 rounded-full bg-warning/15 px-2 py-0.5 text-xs text-warning" data-testid="needs-review"><x-icon name="alert" class="size-3.5" /> {{ __('planning.needs_review') }}</span>
                    @endif
                @endif
            </div>
            @if ($closingNegative)
                <p class="mt-3 flex items-start gap-2 rounded-[12px] bg-danger/10 px-3 py-2 text-sm text-danger">
                    <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
                    {{ __('planning.deficit_carried', ['amount' => Format::money(ltrim($closing, '-'), $cur), 'month' => Format::month($month->addMonth())]) }}
                </p>
            @endif
        </x-card>

        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Expenses --}}
            <x-card :title="__('planning.expenses')" class="lg:col-span-2" padding="p-0">
                <x-slot:actions>
                    @if ($canEdit)
                        <a href="{{ route('workspace.categories', $workspace) }}" class="inline-flex min-h-11 items-center text-sm text-mint hover:underline">{{ __('planning.manage_categories') }}</a>
                    @endif
                </x-slot:actions>
                @if ($categories->isEmpty())
                    <div class="p-5">
                        <x-empty-state icon="calendar" :title="__('planning.no_categories')" :text="__('planning.no_categories_text')">
                            @if ($canEdit)<x-button :href="route('workspace.categories', $workspace)" icon="plus">{{ __('planning.add_category') }}</x-button>@endif
                        </x-empty-state>
                    </div>
                @else
                    @php
                        // Lines with no budget and no spending this month stay out of the way.
                        $quietCount = $categories->filter(fn ($cat) => ($row->categories[(string) $cat->id]->planned ?? '0.00') === '0.00' && ($row->categories[(string) $cat->id]->actual ?? '0.00') === '0.00')->count();
                    @endphp
                    <div x-data="lineFilter">
                    @if ($categories->count() > 4)
                        <div class="border-b border-line px-4 py-3 sm:px-5">
                            <label class="relative block">
                                <span class="sr-only">{{ __('planning.search_lines') }}</span>
                                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted" />
                                <input type="search" x-model="q" placeholder="{{ __('planning.search_lines') }}" autocomplete="off" enterkeyhint="search" data-testid="line-search"
                                       class="block h-11 w-full rounded-[12px] border border-line bg-surface pl-9 pr-3 text-base sm:text-sm">
                            </label>
                        </div>
                    @endif
                    @if ($canEdit)
                        <p class="px-4 py-2 text-xs text-muted sm:px-5" x-show="q === ''">{{ __('planning.drag_hint') }}</p>
                    @endif
                    <p class="sr-only" aria-live="polite" data-lines-live></p>
                    <ul class="divide-y divide-line" data-lines data-move-url="{{ route('workspace.categories.move', [$workspace, '__ID__']) }}" data-error="{{ __('planning.move_failed') }}" data-moved-text="{{ __('planning.line_moved') }}">
                        @foreach ($categories as $category)
                            @php
                                $c = $row->categories[(string) $category->id] ?? null;
                                $planned = $c?->planned ?? '0.00';
                                $actual = $c?->actual ?? '0.00';
                                $status = $c?->status ?? 'none';
                                $remaining = $c?->remaining ?? '0.00';
                                $original = $originals[$category->id] ?? null;
                                $quiet = $planned === '0.00' && $actual === '0.00';
                                $subTotal = $category->children->reduce(fn ($carry, $s) => $carry->plus($subLines[$s->id]['planned']), \Brick\Math\BigDecimal::zero());
                                $note = $subTotal->isPositive() ? __('planning.includes_sub_lines', ['amount' => Format::money((string) $subTotal->toScale(2), $cur)]) : '';
                            @endphp
                            <li data-line="{{ $category->public_id }}" data-parent="" data-name="{{ $category->name }}" data-search="{{ $category->name }} {{ $category->children->pluck('name')->join(' ') }}" x-show="visible($el)" @if ($quiet) x-cloak data-quiet @endif class="flex items-center">
                                @if ($canEdit)
                                    <button type="button" data-grip class="flex min-h-14 w-10 shrink-0 items-center justify-center self-stretch text-muted hover:text-fg" aria-label="{{ __('planning.move_line', ['line' => $category->name]) }}"><x-icon name="grip" class="size-5" /></button>
                                @endif
                                <button type="button" @disabled(! $canEdit)
                                    class="flex min-w-0 flex-1 items-center gap-3 py-3 pr-4 text-left hover:bg-elevated/60 disabled:cursor-default sm:pr-5 {{ $canEdit ? '' : 'pl-4 sm:pl-5' }}"
                                    x-on:click="edit = { type: 'category', target: @js($category->public_id), name: @js($category->name), amount: @js(Format::input($planned)), note: @js($note), fixed: @js($fixed[$category->id] ?? ['mode' => 'manual', 'day' => 1, 'several' => false]) }; $dispatch('open-sheet', 'edit-line')"
                                    data-testid="category-row">
                                    <x-category-dot :category="$category" />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between sm:gap-2">
                                            <span class="break-words font-medium sm:truncate">{{ $category->name }}</span>
                                            <span class="amount text-sm"><span class="text-fg">{{ Format::money($actual, $cur) }}</span> <span class="text-muted">/ {{ Format::money($planned, $cur) }}</span></span>
                                        </div>
                                        <x-progress class="mt-2" :pct="$c?->usedPct ?? ($status === 'unplanned' ? 100 : 0)" :status="$status" :label="$category->name" />
                                        <div class="mt-1.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <x-status-badge :status="$status" />
                                            <span class="amount text-muted">
                                                @if (str_starts_with($remaining, '-'))
                                                    {{ __('finance.over_by', ['amount' => Format::money(ltrim($remaining, '-'), $cur)]) }}
                                                @else
                                                    {{ __('finance.left', ['amount' => Format::money($remaining, $cur)]) }}
                                                @endif
                                                @if ($original !== null && \Brick\Math\BigDecimal::of($original)->compareTo(\Brick\Math\BigDecimal::of($planned)) !== 0)
                                                    · {{ __('planning.original_plan', ['amount' => Format::money($original, $cur)]) }}
                                                @endif
                                            </span>
                                        </div>
                                    </div>
                                </button>
                            </li>
                            @foreach ($category->children as $sub)
                                @php
                                    $s = $subLines[$sub->id];
                                @endphp
                                <li data-line="{{ $sub->public_id }}" data-parent="{{ $category->public_id }}" data-name="{{ $sub->name }}" data-search="{{ $sub->name }} {{ $category->name }}" x-show="visible($el)" @if ($quiet) x-cloak data-quiet @endif class="flex items-center bg-surface/40 pl-5" data-testid="sub-line">
                                    @if ($canEdit)
                                        <button type="button" data-grip class="flex min-h-11 w-10 shrink-0 items-center justify-center self-stretch text-muted hover:text-fg" aria-label="{{ __('planning.move_line', ['line' => $sub->name]) }}"><x-icon name="grip" class="size-4" /></button>
                                    @endif
                                    <button type="button" @disabled(! $canEdit) class="flex min-h-11 min-w-0 flex-1 items-center gap-2 py-2 pr-4 text-left text-sm hover:bg-elevated/60 disabled:cursor-default sm:pr-5"
                                        x-on:click="edit = { type: 'category', target: @js($sub->public_id), name: @js($category->name.' › '.$sub->name), amount: @js(Format::input($s['planned'])), note: '', fixed: @js($fixed[$sub->id] ?? ['mode' => 'manual', 'day' => 1, 'several' => false]) }; $dispatch('open-sheet', 'edit-line')">
                                        <x-category-dot :category="$sub" size="size-7" />
                                        <span class="flex min-w-0 flex-1 flex-col sm:flex-row sm:justify-between sm:gap-2">
                                        <span class="break-words sm:truncate">{{ $sub->name }}</span>
                                        <span class="amount text-xs sm:text-sm">{{ Format::money($s['actual'], $cur) }} <span class="text-muted">/ {{ Format::money($s['planned'], $cur) }}</span></span>
                                        </span>
                                    </button>
                                </li>
                            @endforeach
                        @endforeach
                        @isset($row->categories['uncategorized'])
                            <li class="flex items-center gap-3 px-4 py-3 sm:px-5">
                                <x-category-dot />
                                <span class="flex-1 font-medium">{{ __('planning.uncategorized') }}</span>
                                <span class="amount text-sm">{{ Format::money($row->categories['uncategorized']->actual, $cur) }}</span>
                            </li>
                        @endisset
                    </ul>
                    <p x-show="none" x-cloak class="px-5 py-4 text-sm text-muted" data-testid="line-search-none">{{ __('planning.search_none') }}</p>
                    @if ($quietCount > 0)
                        <button type="button" x-show="q === ''" class="flex min-h-11 w-full items-center justify-center gap-1 border-t border-line text-sm text-mint hover:bg-elevated/60" x-on:click="all = ! all" x-bind:aria-expanded="all" data-testid="show-all-categories">
                            <span x-show="! all">{{ __('planning.show_all_categories', ['count' => $quietCount]) }}</span>
                            <span x-show="all" x-cloak>{{ __('planning.hide_empty_categories') }}</span>
                        </button>
                    @endif
                    </div>
                @endif
                <div class="flex items-center justify-between border-t border-line px-4 py-3 text-sm sm:px-5">
                    <span class="font-semibold">{{ __('planning.total') }}</span>
                    <span class="amount font-semibold">{{ Format::money($row->actualExpenses, $cur) }} <span class="font-normal text-muted">/ {{ Format::money($row->plannedExpenses, $cur) }}</span></span>
                </div>
            </x-card>

            <div class="space-y-6">
                {{-- Income --}}
                <x-card :title="__('planning.income')">
                    <x-slot:actions>
                        <a href="{{ route('workspace.income', $workspace) }}" class="inline-flex min-h-11 items-center text-sm text-mint hover:underline">{{ __('planning.manage_income') }}</a>
                    </x-slot:actions>
                    @if ($sources->isEmpty())
                        <p class="text-sm text-muted">{{ __('planning.no_income') }}</p>
                        @if ($canEdit)<x-button :href="route('workspace.income', $workspace)" size="sm" class="mt-3" icon="plus">{{ __('planning.add_income') }}</x-button>@endif
                    @else
                        <ul class="space-y-3">
                            @foreach ($sources as $source)
                                @php
                                    $lines = $incomeEntries->where('income_source_id', $source->id);
                                    $sourcePlanned = $lines->reduce(fn ($carry, $e) => $carry->plus($e->amount), \Brick\Math\BigDecimal::zero());
                                @endphp
                                @continue((! $source->active || in_array($source->id, $startsLater ?? [], true)) && $lines->isEmpty())
                                <li class="rounded-[12px] bg-surface p-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <button type="button" class="min-h-11 truncate text-left font-medium hover:underline disabled:no-underline" @disabled(! $canEdit)
                                            x-on:click="edit = { type: 'income_source', target: @js($source->public_id), name: @js($source->name), amount: @js(Format::input((string) $sourcePlanned->toScale(2))), note: @js($lines->whereNotNull('recurring_rule_id')->isNotEmpty() ? __('planning.recurring_note') : '') }; $dispatch('open-sheet', 'edit-line')">
                                            {{ $source->name }}
                                        </button>
                                        @php($payCount = $lines->where('status', '!=', 'cancelled')->count())
                                        @if (($source->frequency === 'biweekly' && $payCount >= 3) || ($source->frequency === 'weekly' && $payCount >= 5))
                                            <span class="shrink-0 rounded-full bg-accent/15 px-2 py-0.5 text-xs text-accent" title="{{ __('planning.extra_pay_hint') }}" data-testid="extra-pay">{{ __('planning.pay_count', ['count' => $payCount]) }}</span>
                                        @endif
                                        <span class="ml-auto shrink-0 amount text-sm">{{ Format::money((string) $sourcePlanned->toScale(2), $cur) }}</span>
                                    </div>
                                    @foreach ($lines as $entry)
                                        @php($line = $row->incomeLines['entry-'.$entry->id] ?? null)
                                        <div class="mt-2 flex items-center justify-between gap-2 text-xs text-muted">
                                            <span>{{ $entry->expected_date ? Format::date($entry->expected_date) : Format::month($month) }}</span>
                                            <span class="flex items-center gap-2">
                                                @if ($entry->status === 'received')
                                                    <span class="amount text-accent">{{ __('finance.received') }} {{ Format::money($line['actual'] ?? '0', $cur) }}</span>
                                                @elseif ($entry->status === 'cancelled')
                                                    <span class="line-through">{{ Format::money($entry->amount, $cur) }}</span> {{ __('finance.cancelled') }}
                                                @else
                                                    <span class="amount">{{ Format::money($entry->amount, $cur) }} · {{ __('finance.expected') }}</span>
                                                    @includeIf('ledger.partials.receive-button', ['entry' => $entry])
                                                @endif
                                            </span>
                                        </div>
                                    @endforeach
                                </li>
                            @endforeach
                        </ul>
                        <div class="mt-3 flex justify-between border-t border-line pt-3 text-sm">
                            <span class="text-muted">{{ __('finance.actual_income') }}</span>
                            <x-amount :value="$row->actualIncome" :currency="$cur" kind="income" size="sm" :show-label="false" />
                        </div>
                    @endif
                </x-card>

                {{-- Savings --}}
                <x-card :title="__('planning.savings')" :subtitle="__('planning.savings_hint')">
                    @if ($goals->isEmpty())
                        <p class="text-sm text-muted">{{ __('planning.no_goals') }}</p>
                    @else
                        <ul class="space-y-2">
                            @foreach ($goals as $goal)
                                @php($s = $row->savingsLines[(string) $goal->id] ?? ['planned' => '0.00', 'actual' => '0.00'])
                                <li class="flex items-center justify-between gap-2 text-sm">
                                    <button type="button" class="min-h-11 truncate text-left hover:underline disabled:no-underline" @disabled(! $canEdit)
                                        x-on:click="edit = { type: 'goal', target: @js($goal->public_id), name: @js($goal->name), amount: @js(Format::input($s['planned'])), note: '' }; $dispatch('open-sheet', 'edit-line')">{{ $goal->name }}@if ($goal->status === 'paused') <span class="text-xs text-muted">({{ mb_strtolower(__('goals.states.paused')) }})</span>@endif</button>
                                    <span class="amount">{{ Format::money($s['actual'], $cur) }} <span class="text-muted">/ {{ Format::money($s['planned'], $cur) }}</span></span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-card>

                {{-- Month actions --}}
                @if ($canEdit)
                    <x-card :title="__('planning.month_actions')">
                        <div class="space-y-2">
                            {{-- Only offered when the previous month exists in this space. --}}
                            @if ($prevYm >= $workspace->startMonth()->format('Y-m'))
                                <form method="POST" action="{{ route('workspace.planning.copy-month', $workspace) }}" data-testid="copy-previous">
                                    @csrf
                                    <input type="hidden" name="from" value="{{ $prevYm }}">
                                    <input type="hidden" name="to" value="{{ $ym }}">
                                    <x-button variant="secondary" size="sm" icon="copy" class="w-full">{{ __('planning.copy_previous', ['month' => Format::month($month->subMonth())]) }}</x-button>
                                </form>
                            @endif
                            @if (! $row->isFuture())
                                <form method="POST" action="{{ route('workspace.planning.close', $workspace) }}">
                                    @csrf
                                    @if ($isClosed) @method('DELETE') @endif
                                    <input type="hidden" name="month" value="{{ $ym }}">
                                    @if (! $isClosed && $row->isCurrent())
                                        <p class="mb-1 text-xs text-warning" data-testid="close-early-warning">{{ __('planning.close_early_warning', ['date' => Format::date(now()->toImmutable()->endOfMonth())]) }}</p>
                                        <label class="mb-1 flex items-center gap-2 text-xs"><input type="checkbox" name="confirm_early" value="1" required class="size-5"> {{ __('planning.close_early_confirm') }}</label>
                                    @endif
                                    @error('month')<p class="mb-1 text-xs text-danger" role="alert">{{ $message }}</p>@enderror
                                    <x-button variant="ghost" size="sm" icon="lock" class="w-full">{{ $isClosed ? __('planning.reopen_month') : __('planning.close_month') }}</x-button>
                                </form>
                                @unless ($isClosed)<p class="text-xs text-muted">{{ __('planning.close_hint') }}</p>@endunless
                            @endif
                            <a href="{{ route('workspace.recurring', $workspace) }}" class="block pt-1 text-center text-sm text-mint hover:underline">{{ __('recurring.title') }}</a>
                            <a href="{{ route('workspace.planning.history', $workspace) }}" class="block pt-1 text-center text-sm text-mint hover:underline">{{ __('planning.history') }}</a>
                        </div>
                    </x-card>
                @endif

                {{-- Adjustments --}}
                <x-card :title="__('planning.adjustments')" :subtitle="__('planning.adjustments_hint')">
                    @foreach ($adjustments as $adj)
                        <div class="mb-2 flex items-center justify-between gap-2 text-sm">
                            <span class="min-w-0 flex-1 truncate">{{ $adj->reason }}</span>
                            <x-amount :value="$adj->amount" :currency="$cur" size="sm" :show-label="false" />
                            @if ($canEdit)
                                <form method="POST" data-confirm="{{ __('common.dialog.irreversible') }}" action="{{ route('workspace.planning.adjustments.destroy', [$workspace, $adj]) }}">
                                    @csrf @method('DELETE')
                                    <button class="inline-flex size-11 items-center justify-center text-muted hover:text-danger" aria-label="{{ __('common.delete') }}"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                    @if ($canEdit)
                        <form method="POST" action="{{ route('workspace.planning.adjustments.store', $workspace) }}" class="mt-2 space-y-2">
                            @csrf
                            <input type="hidden" name="month" value="{{ $ym }}">
                            <x-input name="amount" id="adj_amount" inputmode="decimal" :label="__('planning.adjustment_amount')" :hint="__('planning.adjustment_amount_hint')" />
                            <x-input name="reason" id="adj_reason" :label="__('planning.adjustment_reason')" maxlength="200" />
                            <x-button size="sm" variant="secondary" class="w-full">{{ __('planning.add_adjustment') }}</x-button>
                        </form>
                    @endif
                </x-card>
            </div>
        </div>

        @include('planning.partials.annual-bills')

        {{-- Edit a line (Scenario D: this month / this month and after / every month) --}}
        <x-bottom-sheet name="edit-line" :title="__('planning.edit_plan')">
            <form method="POST" action="{{ route('workspace.planning.line', $workspace) }}" class="space-y-4">
                @csrf @method('PUT')
                <input type="hidden" name="target_type" x-bind:value="edit.type">
                <input type="hidden" name="target" x-bind:value="edit.target">
                <input type="hidden" name="month" value="{{ $ym }}">
                <p class="text-sm"><span class="text-muted">{{ __('planning.line') }}{{ app()->getLocale() === 'fr' ? ' :' : ':' }}</span> <strong x-text="edit.name"></strong> · <span class="capitalize">{{ Format::month($month) }}</span></p>
                <div x-data="amountField('')" x-effect="raw = edit.amount" class="space-y-1.5">
                    <label for="plan_amount" class="block text-sm font-medium">{{ __('planning.planned_amount') }}</label>
                    <input id="plan_amount" name="amount" x-model="raw" x-on:input="edit.amount = raw" inputmode="decimal" autocomplete="off" required
                           class="amount block h-12 w-full rounded-[12px] border border-line bg-surface px-3 text-lg">
                    <p class="text-xs text-muted" x-show="preview">= <span x-text="preview"></span></p>
                    <p class="text-xs text-muted" x-show="edit.note" x-text="edit.note"></p>
                </div>
                <fieldset class="space-y-2">
                    <legend class="mb-1 text-sm font-medium">{{ __('planning.apply_to') }}</legend>
                    @foreach (['month' => __('planning.scope_month'), 'forward' => __('planning.scope_forward'), 'year' => __('planning.scope_year')] as $value => $label)
                        <label class="flex items-center gap-3 rounded-[12px] border border-line px-3 py-2.5 text-sm has-[:checked]:border-accent">
                            <input type="radio" name="scope" value="{{ $value }}" @checked($value === 'month') class="accent-[var(--c-accent)]"> {{ $label }}
                        </label>
                    @endforeach
                </fieldset>
                <p class="text-xs text-muted">{{ __('planning.actuals_untouched') }}</p>
                <x-button class="w-full" size="lg">{{ __('common.save') }}</x-button>
            </form>
            {{-- Rent, car, phone: the same amount every month, recorded by itself or with one tap. --}}
            <details class="mt-4 rounded-[12px] border border-line px-3 py-2" x-show="edit.type === 'category'" data-testid="fixed-expense">
                <summary class="flex min-h-11 cursor-pointer items-center text-sm font-medium text-mint">{{ __('planning.fixed.title') }}</summary>
                <p class="mt-2 text-sm" x-show="edit.fixed?.several">{{ __('planning.fixed.several') }} <a href="{{ route('workspace.recurring', $workspace) }}" class="text-mint underline">{{ __('recurring.title') }}</a></p>
                <form method="POST" action="{{ route('workspace.planning.fixed', $workspace) }}" class="mt-2 space-y-3 pb-2" x-show="! edit.fixed?.several">
                    @csrf
                    <input type="hidden" name="target" x-bind:value="edit.target">
                    <input type="hidden" name="month" value="{{ $ym }}">
                    @foreach (['manual', 'ask', 'auto'] as $mode)
                        <label class="flex items-start gap-3 rounded-[12px] border border-line px-3 py-2.5 text-sm has-[:checked]:border-accent">
                            <input type="radio" name="mode" value="{{ $mode }}" x-bind:checked="edit.fixed?.mode === '{{ $mode }}'" class="mt-0.5 size-4 accent-[var(--c-accent)]">
                            <span>{{ __('planning.fixed.modes.'.$mode) }}<span class="block text-xs text-muted">{{ __('planning.fixed.helps.'.$mode) }}</span></span>
                        </label>
                    @endforeach
                    <label class="flex items-center justify-between gap-3 text-sm"><span>{{ __('planning.fixed.day_long') }}</span>
                        <input type="number" name="day" min="1" max="31" required x-bind:value="edit.fixed?.day" class="h-11 w-20 rounded-[12px] border border-line bg-surface px-3 text-center"></label>
                    <x-button variant="secondary" class="w-full">{{ __('common.save') }}</x-button>
                </form>
            </details>
            {{-- A raise or a rent increase: new amount from a month on (recurring item split, history kept). --}}
            <details class="mt-4 rounded-[12px] border border-line px-3 py-2" x-show="edit.type !== 'goal'" data-testid="change-from">
                <summary class="cursor-pointer text-sm font-medium text-mint">{{ __('planning.change_from_title') }}</summary>
                <form method="POST" action="{{ route('workspace.planning.change-from', $workspace) }}" class="mt-3 space-y-3">
                    @csrf
                    <input type="hidden" name="target_type" x-bind:value="edit.type">
                    <input type="hidden" name="target" x-bind:value="edit.target">
                    <div class="grid grid-cols-2 gap-2">
                        <x-input name="amount" id="cf_amount" inputmode="decimal" :label="__('planning.new_amount')" required />
                        <x-input name="month" id="cf_month" type="month" :label="__('planning.effective_month')" :value="$month->addMonth()->format('Y-m')" required />
                    </div>
                    <p class="text-xs text-muted">{{ __('planning.change_from_help') }}</p>
                    <x-button variant="secondary" class="w-full">{{ __('planning.change_from_action') }}</x-button>
                </form>
            </details>
        </x-bottom-sheet>
        @includeWhen($canEdit, 'planning.partials.move-line', ['parents' => $categories])
        @include('planning.partials.add-line', ['month' => $month])
    </div>
</x-layouts.app>
