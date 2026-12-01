@php use App\Modules\Shared\Support\Format; use App\Modules\Ledger\Models\Transaction; $cur = $workspace->currency; @endphp
<x-layouts.app :title="__('nav.transactions')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('nav.transactions') }}</h1>
            <p class="text-sm text-muted">{{ __('ledger.subtitle') }}</p>
        </div>
        <x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-sheet', 'quick-add')">{{ __('nav.add') }}</x-button>
    </x-slot:header>

    {{-- Search and filters --}}
    <form method="GET" class="mb-5 space-y-3" x-data="{ open: @js($filtered) }">
        <div class="flex gap-2">
            <label for="tx_q" class="sr-only">{{ __('common.search') }}</label>
            <div class="relative flex-1">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-3 size-5 text-muted" />
                <input id="tx_q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('ledger.search_placeholder') }}" class="h-11 w-full rounded-[12px] border border-line bg-surface pl-10 pr-3">
            </div>
            <x-button type="button" variant="secondary" icon="list" x-on:click="open = !open" x-bind:aria-expanded="open">{{ __('common.filter') }}</x-button>
        </div>
        <div x-show="open" x-cloak class="grid gap-3 rounded-[16px] border border-line bg-card p-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-select name="type" id="f_type" :label="__('ledger.type')" :value="$filters['type'] ?? ''" :placeholder="__('common.all')" :options="['expense' => __('ledger.expense'), 'income' => __('ledger.income'), 'savings' => __('ledger.savings_badge')]" />
            <x-select name="category" id="f_category" :label="__('ledger.category')" :value="$filters['category'] ?? ''" :placeholder="__('common.all')" :options="$categories->mapWithKeys(fn ($c) => [$c->public_id => $c->name])->all()" />
            @if ($workspace->type !== 'personal')
                <x-select name="member" id="f_member" :label="__('ledger.member')" :value="$filters['member'] ?? ''" :placeholder="__('common.all')" :options="['shared' => __('finance.shared')] + $members" />
            @endif
            <div class="grid grid-cols-2 gap-2">
                <x-input name="min" id="f_min" inputmode="decimal" :label="__('ledger.min')" :value="$filters['min'] ?? ''" />
                <x-input name="max" id="f_max" inputmode="decimal" :label="__('ledger.max')" :value="$filters['max'] ?? ''" />
            </div>
            <x-input name="from" id="f_from" type="date" :label="__('common.from')" :value="$filters['from'] ?? ''" />
            <x-input name="to" id="f_to" type="date" :label="__('common.to')" :value="$filters['to'] ?? ''" />
            <div class="flex items-end gap-2 sm:col-span-2">
                <x-button>{{ __('common.apply') }}</x-button>
                @if ($filtered)<x-button variant="ghost" :href="route('workspace.transactions', $workspace)">{{ __('common.reset') }}</x-button>@endif
            </div>
        </div>
    </form>

    @if ($transactions->isEmpty())
        <x-empty-state icon="list" :title="$filtered ? __('ledger.no_results') : __('ledger.empty_title')" :text="$filtered ? __('ledger.no_results_text') : __('ledger.empty_text')">
            @unless ($filtered)
                <x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-sheet', 'quick-add')">{{ __('nav.add') }}</x-button>
            @endunless
        </x-empty-state>
    @else
        <div class="space-y-5">
            @foreach ($transactions->groupBy(fn ($t) => $t->occurred_on->toDateString()) as $date => $items)
                <section>
                    <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">{{ Format::date($date) }}</h2>
                    <ul class="divide-y divide-line rounded-[16px] border border-line/60 bg-card">
                        @foreach ($items as $tx)
                            @if ($tx instanceof \App\Modules\Goals\Models\GoalMovement)
                                {{-- Money put aside in a goal: shown, never counted as spending. --}}
                                <li class="flex items-center gap-3 px-4 py-3" data-testid="savings-row">
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-[12px] bg-mint/15 text-mint"><x-icon name="piggy" class="size-[18px]" /></span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-medium">{{ $tx->goal?->name }}</p>
                                        <p class="truncate text-xs text-muted"><span class="mr-1 rounded-full bg-mint/15 px-1.5 text-xs font-medium text-mint">{{ __('ledger.savings_badge') }}</span>{{ __('goals.movement_types.'.$tx->type) }} @if ($workspace->type !== 'personal') · {{ $tx->member?->name ?? __('finance.shared') }} @endif</p>
                                    </div>
                                    <span class="amount text-right font-semibold text-mint">
                                        {{ $tx->type === 'withdrawal' ? '←' : '→' }} {{ Format::money($tx->amount, $cur) }}
                                        <span class="sr-only">{{ __('ledger.savings_not_spending') }}</span>
                                    </span>
                                    <a href="{{ route('workspace.goals.show', [$workspace, $tx->goal]) }}" class="tap inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-muted hover:bg-elevated hover:text-fg" aria-label="{{ __('ledger.open_goal', ['goal' => $tx->goal?->name]) }}"><x-icon name="chevron-right" class="size-4" /></a>
                                </li>
                                @continue
                            @endif
                            @php($canEdit = auth()->user()->can('update', $tx))
                            @php($catName = $tx->category?->name ?? ($tx->type === 'income' ? __('ledger.income') : __('planning.uncategorized')))
                            @php($title = $tx->description ?: ($tx->merchant ?: $catName))
                            <li class="flex items-center gap-3 px-4 py-3" data-testid="transaction-row">
                                @if ($tx->type === 'income')
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-[12px] bg-accent/15 text-accent"><x-icon name="income" class="size-[18px]" /></span>
                                @else
                                    <x-category-dot :category="$tx->category" />
                                @endif
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-medium">{{ $title }}
                                        @if ($tx->is_auto)<span class="ml-1 rounded-full bg-mint/15 px-1.5 text-xs font-medium text-mint" title="{{ __('ledger.auto_recorded') }}" data-testid="auto-badge">{{ __('ledger.auto') }}</span>@endif</p>
                                    <p class="truncate text-xs text-muted">
                                        {{-- No "Leisure / Leisure": the category is not repeated under itself. --}}
                                        {{ $title === $catName ? ($tx->type === 'income' ? __('ledger.income') : __('ledger.expense')) : $catName }}
                                        @if ($workspace->type !== 'personal') · {{ $tx->member?->name ?? __('finance.shared') }} @endif
                                        @if ($tx->merchant && $tx->description) · {{ $tx->merchant }} @endif
                                    </p>
                                </div>
                                <span class="amount text-right font-semibold {{ $tx->type === 'income' ? 'text-accent' : '' }}">
                                    {{ $tx->type === 'income' ? '+' : '−' }}{{ Format::money($tx->amount, $cur) }}
                                    <span class="sr-only">{{ $tx->type === 'income' ? __('finance.income') : __('finance.expense') }}</span>
                                </span>
                                <div class="relative" x-data="{ menu: false, up: false }" x-on:click.outside="menu = false">
                                    <button type="button" class="tap inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-muted hover:bg-elevated hover:text-fg" x-on:click="up = $el.getBoundingClientRect().bottom + 190 > window.innerHeight - 80; menu = !menu" aria-label="{{ __('common.actions') }}" x-bind:aria-expanded="menu">
                                        <x-icon name="more" class="size-4" />
                                    </button>
                                    <div x-show="menu" x-cloak x-bind:class="up ? 'bottom-full mb-1' : 'top-full mt-1'" class="absolute right-0 z-20 w-44 rounded-[12px] border border-line bg-elevated p-1 text-sm shadow-xl">
                                        @if ($canEdit)
                                            <button type="button" class="flex min-h-11 w-full items-center gap-2 rounded-[10px] px-3 py-2 hover:bg-card" x-on:click="menu = false; $dispatch('open-lazy', @js(route('workspace.transactions.edit', [$workspace, $tx])))"><x-icon name="edit" class="size-4" /> {{ __('common.edit') }}</button>
                                        @endif
                                        <form method="POST" action="{{ route('workspace.transactions.duplicate', [$workspace, $tx]) }}">@csrf
                                            <button class="flex min-h-11 w-full items-center gap-2 rounded-[10px] px-3 py-2 hover:bg-card"><x-icon name="copy" class="size-4" /> {{ __('common.duplicate') }}</button>
                                        </form>
                                        @if ($canEdit && $tx->recurring_rule_id && $tx->type === 'expense' && \App\Modules\Shared\Support\Installed::unpaid())
                                            <form method="POST" action="{{ route('workspace.transactions.unpaid', [$workspace, $tx]) }}">@csrf
                                                <button class="flex min-h-11 w-full items-center gap-2 rounded-[10px] px-3 py-2 text-warning hover:bg-card"><x-icon name="clock" class="size-4" /> {{ __('recurring.due.unpaid') }}</button>
                                            </form>
                                        @endif
                                        @if ($canEdit)
                                            <form method="POST" action="{{ route('workspace.transactions.destroy', [$workspace, $tx]) }}">@csrf @method('DELETE')
                                                <button class="flex min-h-11 w-full items-center gap-2 rounded-[10px] px-3 py-2 text-danger hover:bg-card"><x-icon name="trash" class="size-4" /> {{ __('common.delete') }}</button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </li>
                            {{-- Sent back with an error: this form is shown again, open. --}}
                            @if ($canEdit && old('_tx') === $tx->public_id && $errors->any())
                                @push('sheets')
                                    <x-bottom-sheet :name="'tx-'.$tx->public_id" :title="__('ledger.edit')" x-init="$nextTick(() => show())">
                                        @include('ledger.partials.form', ['tx' => $tx, 'categories' => $categories, 'members' => $members])
                                    </x-bottom-sheet>
                                @endpush
                            @endif
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
            <div>{{ $transactions->links() }}</div>
            <form method="GET" class="flex items-center gap-2 text-sm" data-testid="per-page">
                @foreach (request()->except(['per_page', 'page']) as $k => $v)
                    @if (is_string($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
                @endforeach
                <label for="per_page" class="text-muted">{{ __('ledger.per_page') }}</label>
                <select id="per_page" name="per_page" x-data x-on:change="$el.form.submit()" class="h-10 rounded-[10px] border border-line bg-surface px-2">
                    @foreach ([25, 50, 100] as $n)
                        <option value="{{ $n }}" @selected($transactions->perPage() === $n)>{{ $n }}</option>
                    @endforeach
                </select>
                <noscript><button class="text-mint">OK</button></noscript>
            </form>
        </div>
    @endif
</x-layouts.app>
