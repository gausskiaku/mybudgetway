@php
    use App\Modules\Engine\Settlement;
    use App\Modules\Shared\Support\Format;
    $cur = $workspace->currency;
    $r = $report['result'];
    $names = $report['names'];
    $goalNames = $report['goal_names'] ?? [];
    $party = fn (string $k) => $k === Settlement::JOINT ? __('household.settlement.joint') : (str_starts_with($k, 'goal:') ? __('household.settlement.goal_party', ['name' => $goalNames[$k] ?? ($goals->firstWhere('public_id', substr($k, 5))?->name ?? '?')]) : ($names[$k] ?? '?'));
    $money = fn ($a) => Format::money($a, $cur);
    $isZero = fn ($a) => Settlement::cents((string) $a) === 0;
    // A default percentage as people type it: 50, 33,34.
    $pct = fn (int $c) => str_replace('.', app()->getLocale() === 'fr' ? ',' : '.', rtrim(rtrim(Settlement::str($c), '0'), '.'));
    $closedModel = $report['settlement'];
    $isLast = $closedModel && $history->first()?->is($closedModel);
@endphp
<x-layouts.app :title="__('household.settlement.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('household.settlement.title') }}</h1>
            <p class="text-sm text-muted">{{ __('household.settlement.subtitle') }} · <a href="{{ route('workspace.household', $workspace) }}" class="text-mint underline">{{ __('household.title') }}</a></p>
        </div>
        <x-month-switcher :month="\Carbon\CarbonImmutable::parse($month.'-01')" route="workspace.household.settlement" :params="[$workspace]" />
    </x-slot:header>

    <div class="space-y-4">
        @if ($errors->any())
            <x-card><ul class="space-y-1 text-sm text-danger" role="alert">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></x-card>
        @endif

        {{-- The result in a few sentences, written out. --}}
        <x-card data-testid="settlement-summary">
            <div class="flex flex-wrap items-center gap-2">
                @if ($report['closed'])
                    <span class="rounded-full bg-elevated px-2 py-0.5 text-xs">{{ __('household.settlement.closed_on', ['date' => Format::date($report['closed_on']), 'name' => $report['closed_by_name']]) }}</span>
                    @if ($closedModel->settled_at)
                        <span class="rounded-full bg-mint/15 px-2 py-0.5 text-xs text-mint" data-testid="settled-badge">{{ __('household.settlement.settled_on', ['date' => Format::date($closedModel->settled_at->toImmutable())]) }}</span>
                    @endif
                @else
                    <span class="rounded-full bg-accent/15 px-2 py-0.5 text-xs text-accent">{{ $closable ? __('household.settlement.preview') : __('household.settlement.in_progress') }}</span>
                @endif
                @if ($r && $r['strict'])<span class="rounded-full bg-danger/15 px-2 py-0.5 text-xs text-danger">{{ __('household.settlement.strict') }}</span>@endif
            </div>

            @if ($r)
                <div class="mt-3 space-y-1.5 text-base font-semibold" data-testid="who-pays">
                    @forelse ($r['transfers'] as $t)
                        <p>{{ match (true) {
                            $t['to'] === Settlement::JOINT => __('household.settlement.transfer_to_joint', ['from' => $party($t['from']), 'amount' => $money($t['amount'])]),
                            $t['from'] === Settlement::JOINT => __('household.settlement.transfer_from_joint', ['to' => $party($t['to']), 'amount' => $money($t['amount'])]),
                            default => __('household.settlement.transfer', ['from' => $party($t['from']), 'to' => $party($t['to']), 'amount' => $money($t['amount'])]),
                        } }}</p>
                    @empty
                        <p>{{ __('household.settlement.no_transfer') }}</p>
                    @endforelse
                </div>
                <div class="mt-3 space-y-1 text-sm">
                    <p>{{ Settlement::cents($r['totals']['result']) >= 0
                        ? __('household.settlement.month_surplus', ['amount' => $money($r['totals']['result'])])
                        : __('household.settlement.month_deficit', ['amount' => $money(ltrim($r['totals']['result'], '-'))]) }}</p>
                    @foreach ($r['members'] as $k => $m)
                        @if (! $isZero($m['owed_after']))
                            <p class="font-semibold text-danger" data-testid="family-owes">{{ __('household.settlement.family_owes', ['name' => $names[$k], 'amount' => $money($m['owed_after'])]) }}</p>
                        @endif
                        @if (! $isZero($m['catch_up_next']))
                            <p class="text-danger">{{ __('household.settlement.catch_up_next', ['name' => $names[$k], 'amount' => $money($m['catch_up_next'])]) }}</p>
                        @endif
                    @endforeach
                    <p data-testid="cash-after">{{ $r['keeper'] === null
                        ? __('household.settlement.cash_joint', ['amount' => $money($r['cash_after'])])
                        : __('household.settlement.cash_member', ['amount' => $money($r['cash_after']), 'name' => $names[$r['keeper']]]) }}</p>
                </div>
            @endif

            @if ($report['problems'] !== [])
                <div class="mt-4 rounded-[12px] border border-danger/40 bg-danger/10 p-3 text-sm" data-testid="problems">
                    <p class="font-semibold text-danger">{{ __('household.settlement.problems_title') }}</p>
                    <ul class="mt-1 list-disc space-y-1 pl-5">@foreach ($report['problems'] as $p)<li>{{ $p }}</li>@endforeach</ul>
                    <a href="{{ route('workspace.transactions', [$workspace, 'month' => $month]) }}" class="mt-2 inline-block text-mint underline">{{ __('household.settlement.fix_link') }}</a>
                </div>
            @endif
            @foreach ($report['notes'] as $n)<p class="mt-2 text-xs text-muted">{{ $n }}</p>@endforeach

            <div class="mt-4 flex flex-wrap gap-2">
                @if (! $report['closed'] && $closable && $canEdit && $report['problems'] === [] && $r)
                    @if (Settlement::cents($r['surplus']) > 0)
                        <x-button type="button" icon="check" x-data x-on:click="$dispatch('open-sheet', 'close-month')" data-testid="close-open">{{ __('household.settlement.close') }}</x-button>
                    @else
                        <form method="POST" action="{{ route('workspace.household.settlement.close', $workspace) }}" data-confirm="{{ __('household.settlement.close_confirm') }}" data-confirm-tone="neutral" data-confirm-title="{{ __('household.settlement.close') }}" data-confirm-action="{{ __('household.settlement.close_short') }}">@csrf
                            <input type="hidden" name="month" value="{{ $month }}">
                            <x-button icon="check" data-testid="close">{{ __('household.settlement.close') }}</x-button>
                        </form>
                    @endif
                @endif
                @if ($report['closed'] && ! $closedModel->settled_at && $canSettle && $r['transfers'] !== [])
                    <form method="POST" action="{{ route('workspace.household.settlement.settled', [$workspace, $closedModel]) }}">@csrf
                        <x-button icon="check" data-testid="mark-settled">{{ __('household.settlement.mark_settled') }}</x-button>
                    </form>
                @endif
                @if ($report['closed'] && $isLast && $canEdit)
                    <form method="POST" action="{{ route('workspace.household.settlement.reopen', [$workspace, $closedModel]) }}" data-confirm="{{ __('household.settlement.reopen_confirm') }}" data-confirm-tone="neutral" data-confirm-title="{{ __('household.settlement.reopen') }}" data-confirm-action="{{ __('household.settlement.reopen') }}">@csrf @method('DELETE')
                        <x-button variant="secondary" data-testid="reopen">{{ __('household.settlement.reopen') }}</x-button>
                    </form>
                @endif
            </div>
        </x-card>

        @if ($r)
            {{-- Each member, figure by figure. --}}
            <x-card :title="__('household.settlement.by_member')">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[40rem] text-sm [&_td+td]:pl-3 [&_th+th]:pl-3 [&_td]:whitespace-nowrap" data-testid="settlement-table">
                        <thead class="text-xs text-muted">
                            <tr>
                                <th class="py-1 text-left">{{ __('household.member') }}</th>
                                <th class="text-right">{{ __('household.settlement.col.due') }}</th>
                                <th class="text-right">{{ __('household.settlement.col.paid') }}</th>
                                <th class="text-right">{{ __('household.settlement.col.equal') }}</th>
                                <th class="text-right">{{ __('household.settlement.col.position') }}</th>
                                <th class="text-right">{{ __('household.settlement.col.owed_before') }}</th>
                                <th class="text-right">{{ __('household.settlement.col.owed_after') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($r['members'] as $k => $m)
                                <tr>
                                    <td class="py-1.5">{{ $names[$k] }}</td>
                                    <td class="amount text-right">{{ $money($m['due']) }}@if (! $isZero($m['catch_up']))<span class="block text-xs text-danger">{{ __('household.settlement.incl_catch_up', ['amount' => $money($m['catch_up'])]) }}</span>@endif</td>
                                    <td class="amount text-right">{{ $money($m['paid']) }}</td>
                                    <td class="amount text-right">{{ $money($m['equal']) }}</td>
                                    <td class="amount text-right font-semibold {{ str_starts_with($m['position'], '-') ? 'text-danger' : ($isZero($m['position']) ? '' : 'text-accent') }}" data-testid="position-{{ $k }}">{{ Format::money($m['position'], $cur, signed: true) }}</td>
                                    <td class="amount text-right">{{ $money($m['owed_before']) }}</td>
                                    <td class="amount text-right font-semibold">{{ $money($m['owed_after']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="border-t border-line text-xs text-muted">
                            <tr><td class="py-1.5">{{ __('household.settlement.total') }}</td><td class="amount text-right">{{ $money($r['totals']['due']) }}</td><td class="amount text-right">{{ $money($r['totals']['paid']) }}</td><td class="amount text-right">{{ $money($r['totals']['equal']) }}</td><td colspan="3"></td></tr>
                        </tfoot>
                    </table>
                </div>
                <p class="mt-2 text-xs text-muted">{{ __('household.settlement.how') }}</p>
            </x-card>

            @if ($r['equal_lines'] !== [])
                <x-card :title="__('household.settlement.equal_lines')">
                    <ul class="divide-y divide-line text-sm">
                        @foreach ($r['equal_lines'] as $line)
                            <li class="flex flex-wrap items-center gap-2 py-1.5">
                                <span class="flex-1">{{ $line['label'] }} · <span class="amount whitespace-nowrap">{{ $money($line['amount']) }}</span></span>
                                <span class="w-full text-xs text-muted">@foreach (array_filter($line['shares'], fn ($s) => ! $isZero($s)) as $k => $s){{ $names[$k] }} {{ $money($s) }}@if (! $loop->last) · @endif @endforeach</span>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif

            @if ($report['by_category'] !== [])
                <x-card :title="__('household.settlement.by_category')">
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[28rem] text-sm [&_td+td]:pl-3 [&_th+th]:pl-3 [&_td]:whitespace-nowrap">
                            <thead class="text-xs text-muted"><tr><th class="py-1 text-left">{{ __('household.settlement.category') }}</th>@foreach ($r['members'] as $k => $m)<th class="text-right">{{ $names[$k] }}</th>@endforeach<th class="text-right">{{ __('household.settlement.total') }}</th></tr></thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($report['by_category'] as $c)
                                    <tr><td class="py-1.5">{{ $c['category'] }}</td>@foreach ($r['members'] as $k => $m)<td class="amount text-right">{{ isset($c['by'][$k]) ? $money($c['by'][$k]) : '—' }}</td>@endforeach<td class="amount text-right font-semibold">{{ $money($c['total']) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-card>
            @endif

            @if (($r['allocations'] ?? []) !== [])
                <x-card :title="__('household.settlement.handed_out')">
                    <ul class="divide-y divide-line text-sm">
                        @foreach ($r['allocations'] as $a)
                            <li class="flex items-center gap-2 py-1.5"><span class="flex-1">{{ $party($a['to']) }}@if ($a['label'] !== '' && ! str_starts_with($a['to'], 'goal:')) · <span class="text-muted">{{ $a['label'] }}</span>@endif</span><span class="amount font-semibold">{{ $money($a['amount']) }}</span></li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        @endif

        {{-- The family cash box. --}}
        <x-card :title="__('household.settlement.cash_title')">
            <p class="amount text-xl font-semibold" data-testid="cash-now">{{ $money($cash['amount']) }}</p>
            {{-- Held by whoever kept it at the last closing, until the next one hands it over. --}}
            @php $holder = $cash['month'] !== null ? $cash['keeper'] : $workspace->cash_keeper_id; @endphp
            <p class="text-sm text-muted">{{ $holder ? __('household.settlement.kept_by', ['name' => $members->firstWhere('id', $holder)?->name ?? __('household.settlement.former_member')]) : __('household.settlement.kept_joint') }}</p>
            @if ($canEdit && Settlement::cents($cash['amount']) > 0)
                <x-button type="button" variant="secondary" class="mt-3" x-data x-on:click="$dispatch('open-sheet', 'withdraw')" data-testid="withdraw-open">{{ __('household.settlement.withdraw') }}</x-button>
            @endif
            @if ($withdrawals->isNotEmpty())
                <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('household.settlement.withdrawals') }}</h3>
                <ul class="mt-1 divide-y divide-line text-sm">
                    @foreach ($withdrawals as $w)
                        <li class="flex items-center gap-3 py-1.5">
                            <span class="w-24 shrink-0 text-muted">{{ Format::month($w->month) }}</span>
                            <span class="flex-1">
                                {{ $w->goal ? __('household.settlement.goal_party', ['name' => $w->goal->name]) : $w->shares->map(fn ($s) => $s->user?->name.' '.Format::money((string) $s->amount, $cur))->join(' · ') }}
                                @if ($w->label && ! $w->goal) · <span class="text-muted">{{ $w->label }}</span>@endif
                                @if ($w->at_closing) <span class="text-xs text-muted">({{ __('household.settlement.at_closing') }})</span>@endif
                            </span>
                            <span class="amount font-semibold">{{ Format::money((string) $w->amount, $cur) }}</span>
                            @if ($canEdit && ! $w->at_closing && $history->first()?->month->format('Y-m') < $w->month->format('Y-m'))
                                <form method="POST" action="{{ route('workspace.household.cash.cancel', [$workspace, $w]) }}" data-confirm="{{ __('household.settlement.cancel_withdrawal') }}">@csrf @method('DELETE')
                                    <button class="text-muted hover:text-danger" aria-label="{{ __('common.delete') }}"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        @if ($history->isNotEmpty())
            <x-card :title="__('household.settlement.history')">
                <ul class="divide-y divide-line text-sm" data-testid="history">
                    @foreach ($history as $h)
                        <li class="flex flex-wrap items-center gap-2 py-1.5">
                            <a href="{{ route('workspace.household.settlement', [$workspace, 'month' => $h->month->format('Y-m')]) }}" class="flex-1 text-mint underline">{{ Format::month($h->month) }}</a>
                            <span class="text-muted">{{ __('household.settlement.history_line', ['cash' => $money((string) $h->cash_after), 'deficit' => $money((string) $h->deficit_after)]) }}</span>
                            @if ($h->settled_at)<span class="rounded-full bg-mint/15 px-2 text-xs text-mint">{{ __('household.settlement.settled') }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            </x-card>
        @endif

        @if ($canEdit)
            <x-card :title="__('household.settlement.settings')">
                <form method="POST" action="{{ route('workspace.household.settlement.settings', $workspace) }}" class="space-y-3">
                    @csrf @method('PUT')
                    <fieldset class="space-y-2 text-sm">
                        <legend class="font-medium">{{ __('household.settlement.payer_default') }}</legend>
                        <label class="flex items-start gap-2"><input type="radio" name="payer_default" value="member" class="mt-1 accent-[var(--c-accent)]" @checked($workspace->payer_default === 'member')> <span>{{ __('household.settlement.payer_member') }}</span></label>
                        <label class="flex items-start gap-2"><input type="radio" name="payer_default" value="joint" class="mt-1 accent-[var(--c-accent)]" @checked($workspace->payer_default !== 'member')> <span>{{ __('household.settlement.payer_joint') }}</span></label>
                    </fieldset>
                    <x-select name="keeper" id="st_keeper" :label="__('household.settlement.keeper')" :placeholder="__('household.settlement.joint')" :value="$members->firstWhere('id', $workspace->cash_keeper_id)?->public_id" :options="$members->pluck('name', 'public_id')->all()" :hint="__('household.settlement.keeper_hint')" />
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="strict" value="1" class="mt-1 accent-[var(--c-accent)]" @checked($workspace->settlement_strict)>
                        <span>{{ __('household.settlement.strict_label') }}<span class="block text-xs text-muted">{{ __('household.settlement.strict_hint') }}</span></span>
                    </label>
                    <x-button variant="secondary">{{ __('common.save') }}</x-button>
                </form>
            </x-card>
        @endif
    </div>

    {{-- "What do we do with the surplus?" when closing a month that has one. --}}
    @if (! $report['closed'] && $closable && $canEdit && $r && $report['problems'] === [] && Settlement::cents($r['surplus']) > 0)
        <x-bottom-sheet name="close-month" :title="__('household.settlement.surplus_title')">
            <form method="POST" action="{{ route('workspace.household.settlement.close', $workspace) }}" class="space-y-4"
                  x-data="{ rows: [], add(type) { this.rows.push({ type, amount: '', goal: '', label: '' }) } }">
                @csrf
                <input type="hidden" name="month" value="{{ $month }}">
                <p class="text-sm">{{ __('household.settlement.surplus_intro', ['amount' => $money($r['surplus'])]) }}</p>
                <template x-for="(row, i) in rows" :key="i">
                    <div class="space-y-2 rounded-[12px] border border-line p-3">
                        <input type="hidden" :name="`hand_out[${i}][type]`" :value="row.type">
                        <div class="flex items-center gap-2">
                            <span class="flex-1 text-sm font-medium" x-text="row.type === 'goal' ? @js(__('household.settlement.to_goal')) : @js(__('household.settlement.to_share'))"></span>
                            <button type="button" class="text-muted hover:text-danger" x-on:click="rows.splice(i, 1)" aria-label="{{ __('common.delete') }}"><x-icon name="trash" class="size-4" /></button>
                        </div>
                        <input :name="`hand_out[${i}][amount]`" x-model="row.amount" inputmode="decimal" placeholder="{{ __('finance.amount') }}" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3" required>
                        <template x-if="row.type === 'goal'">
                            <select :name="`hand_out[${i}][goal]`" x-model="row.goal" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3" required>
                                <option value="">{{ __('household.settlement.pick_goal') }}</option>
                                @foreach ($goals as $g)<option value="{{ $g->public_id }}">{{ $g->name }}</option>@endforeach
                            </select>
                        </template>
                        <template x-if="row.type === 'share'">
                            <div class="grid grid-cols-2 gap-2">
                                @foreach ($r['members'] as $k => $m)
                                    <label class="text-xs">{{ $names[$k] }} (%)
                                        <input :name="`hand_out[${i}][percents][{{ $k }}]`" value="{{ $pct(intdiv(10000, count($r['members'])) + ($loop->first ? 10000 % count($r['members']) : 0)) }}" inputmode="decimal" class="mt-1 block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                                    </label>
                                @endforeach
                            </div>
                        </template>
                        <input :name="`hand_out[${i}][label]`" x-model="row.label" maxlength="120" placeholder="{{ __('household.settlement.label_placeholder') }}" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                    </div>
                </template>
                <div class="flex flex-wrap gap-2">
                    @if ($goals->isNotEmpty())<x-button type="button" variant="secondary" size="sm" x-on:click="add('goal')">{{ __('household.settlement.add_goal') }}</x-button>@endif
                    <x-button type="button" variant="secondary" size="sm" x-on:click="add('share')">{{ __('household.settlement.add_share') }}</x-button>
                </div>
                <p class="text-xs text-muted">{{ __('household.settlement.rest_stays') }}</p>
                <x-button class="w-full" icon="check" data-testid="close">{{ __('household.settlement.close') }}</x-button>
            </form>
        </x-bottom-sheet>
    @endif

    @if ($canEdit && Settlement::cents($cash['amount']) > 0)
        <x-bottom-sheet name="withdraw" :title="__('household.settlement.withdraw')">
            <form method="POST" action="{{ route('workspace.household.cash.withdraw', $workspace) }}" class="space-y-3" x-data="{ type: 'share' }">
                @csrf
                <p class="text-sm text-muted">{{ __('household.settlement.available', ['amount' => $money($cash['amount'])]) }}</p>
                <fieldset class="flex gap-3 text-sm">
                    <label class="flex items-center gap-2"><input type="radio" name="type" value="share" x-model="type" class="accent-[var(--c-accent)]"> {{ __('household.settlement.to_share') }}</label>
                    @if ($goals->isNotEmpty())<label class="flex items-center gap-2"><input type="radio" name="type" value="goal" x-model="type" class="accent-[var(--c-accent)]"> {{ __('household.settlement.to_goal') }}</label>@endif
                </fieldset>
                <x-input name="amount" id="wd_amount" inputmode="decimal" :label="__('finance.amount')" required />
                <div x-show="type === 'share'" class="grid grid-cols-2 gap-2">
                    @foreach ($members as $u)
                        <label class="text-xs">{{ $u->name }} (%)
                            <input name="percents[{{ $u->public_id }}]" value="{{ $pct(intdiv(10000, $members->count()) + ($loop->first ? 10000 % $members->count() : 0)) }}" inputmode="decimal" class="mt-1 block h-11 w-full rounded-[12px] border border-line bg-surface px-3" :disabled="type !== 'share'">
                        </label>
                    @endforeach
                </div>
                @if ($goals->isNotEmpty())
                    <div x-show="type === 'goal'">
                        <select name="goal" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3" :disabled="type !== 'goal'">
                            @foreach ($goals as $g)<option value="{{ $g->public_id }}">{{ $g->name }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <x-input name="label" id="wd_label" :label="__('household.settlement.label')" maxlength="120" />
                <x-button class="w-full" data-testid="withdraw">{{ __('household.settlement.withdraw') }}</x-button>
            </form>
        </x-bottom-sheet>
    @endif
</x-layouts.app>
