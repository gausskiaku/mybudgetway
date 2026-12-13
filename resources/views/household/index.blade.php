@php use App\Modules\Shared\Support\Format; $cur = $workspace->currency; @endphp
<x-layouts.app :title="__('household.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('household.title') }}</h1>
            <p class="text-sm text-muted">{{ __('household.hint') }}</p>
            @if (\App\Modules\Shared\Support\Installed::settlement())
                <a href="{{ route('workspace.household.settlement', $workspace) }}" class="mt-1 inline-flex min-h-11 items-center gap-1 text-sm font-medium text-mint underline" data-testid="settlement-link">{{ __('household.settlement.open_link') }}</a>
                <p class="text-xs text-muted" data-testid="settlement-hint">{{ __('household.settlement.open_hint') }} <a href="{{ route('guide.show', 'closing') }}" class="text-mint underline">{{ __('guide.how') }}</a></p>
            @endif
        </div>
        <x-month-switcher :month="\Carbon\CarbonImmutable::parse($month.'-01')" route="workspace.household" :params="[$workspace]" />
    </x-slot:header>

    <div class="space-y-4">
        <x-card>
            <div class="grid grid-cols-2 gap-4">
                <div><p class="text-xs text-muted">{{ __('household.shared_spending') }}</p><p class="amount text-xl font-semibold" data-testid="shared-total">{{ Format::money($data['total'], $cur) }}</p></div>
                <div><p class="text-xs text-muted">{{ __('household.joint_paid') }}</p><p class="amount text-xl font-semibold">{{ Format::money($data['joint'], $cur) }}</p></div>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[36rem] text-sm" data-testid="split-table">
                    <thead class="text-xs text-muted">
                        <tr><th class="py-1 text-left">{{ __('household.member') }}</th><th class="text-right">{{ __('household.percent') }}</th><th class="text-right">{{ __('household.contributed') }}</th><th class="text-right">{{ __('household.paid') }}</th><th class="text-right">{{ __('household.share_total') }}</th><th class="text-right">{{ __('household.balance') }}</th></tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($data['members'] as $m)
                            <tr>
                                <td class="py-1.5">{{ $m['name'] }}</td>
                                <td class="text-right" data-testid="percent-{{ $m['key'] }}">{{ Format::rate($m['percent']) }}</td>
                                <td class="amount text-right">{{ Format::money($m['contributed'], $cur) }}</td>
                                <td class="amount text-right">{{ Format::money($m['paid'], $cur) }}</td>
                                <td class="amount text-right">{{ Format::money($m['share'], $cur) }}</td>
                                <td class="amount text-right font-semibold {{ str_starts_with($m['balance'], '-') ? 'text-danger' : ($m['balance'] !== '0.00' ? 'text-accent' : '') }}">{{ Format::money($m['balance'], $cur, signed: true) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($canEdit && $starts->isNotEmpty())
                <details class="mt-3 rounded-[12px] border border-line p-3 text-sm" data-testid="member-starts" @if ($starts->contains(fn ($p) => $p->from_month !== null && $p->created_at->gt(now()->subDays(60)))) open @endif>
                    <summary class="inline-flex min-h-11 cursor-pointer items-center text-mint">{{ __('household.starts_title') }}</summary>
                    <p class="text-xs text-muted">{{ __('household.starts_help') }}</p>
                    @foreach ($members->where('id', '!=', $workspace->owner_id) as $u)
                        @continue(! isset($starts[$u->id]))
                        <form method="POST" action="{{ route('workspace.household.start', [$workspace, $u->public_id]) }}" class="mt-2 flex flex-wrap items-center gap-2">
                            @csrf
                            <span class="min-w-0 flex-1">{{ $u->name }} · <span class="text-muted">{{ $starts[$u->id]->from_month ? __('household.since', ['month' => Format::month($starts[$u->id]->from_month)]) : __('household.from_beginning') }}</span></span>
                            <input type="hidden" name="beginning" value="{{ $starts[$u->id]->from_month ? 1 : 0 }}">
                            <x-button size="sm" variant="secondary">{{ $starts[$u->id]->from_month ? __('household.count_beginning') : __('household.count_arrival') }}</x-button>
                        </form>
                    @endforeach
                </details>
            @endif
            <div class="mt-4 space-y-1" data-testid="who-owes">
                @forelse ($data['transfers'] as $t)
                    <p class="text-sm font-semibold">{{ __('household.paid_more', ['name' => $t['to_name'], 'amount' => Format::money($t['amount'], $cur)]) }} {{ __('household.owes', ['from' => $t['from_name'], 'to' => $t['to_name'], 'amount' => Format::money($t['amount'], $cur)]) }}</p>
                @empty
                    <p class="text-sm text-muted">{{ __('household.even') }}</p>
                @endforelse
            </div>
            @if ($canSettle && $data['transfers'] !== [])
                <form method="POST" action="{{ route('workspace.household.settle', $workspace) }}" class="mt-3">@csrf
                    <input type="hidden" name="month" value="{{ $month }}">
                    <x-button icon="check" data-testid="settle">{{ __('household.settle') }}</x-button>
                </form>
            @endif
            @if ($data['settlements']->isNotEmpty())
                <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-muted">{{ __('household.settlements') }}</h3>
                <ul class="mt-1 divide-y divide-line text-sm">
                    @foreach ($data['settlements'] as $s)
                        <li class="flex items-center gap-3 py-1.5">
                            <span class="w-24 shrink-0 text-muted">{{ Format::date($s->settled_on) }}</span>
                            <span class="flex-1">{{ __('household.settlement_line', ['from' => $s->from?->name, 'to' => $s->to?->name]) }}</span>
                            <span class="amount font-semibold">{{ Format::money($s->amount, $cur) }}</span>
                            @if ($canSettle)
                                <form method="POST" action="{{ route('workspace.household.settlements.destroy', [$workspace, $s]) }}" data-confirm="{{ __('household.delete_settlement') }}">@csrf @method('DELETE')
                                    <button class="text-muted hover:text-danger" aria-label="{{ __('common.delete') }}"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        <x-card :title="__('household.rule')">
            <p class="mb-2 text-xs text-muted">{{ $rule['configured'] ? __('household.rule_from', ['month' => Format::month($rule['from'].'-01')]) : __('household.not_configured') }}</p>
            @if ($canEdit)
                <form method="POST" action="{{ route('workspace.household.rule', $workspace) }}" class="space-y-3" x-data="{ mode: @js(old('mode', $rule['mode'])) }">
                    @csrf @method('PUT')
                    <fieldset class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <legend class="sr-only">{{ __('household.rule') }}</legend>
                        @foreach (\App\Modules\Engine\Split::MODES as $mode)
                            <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-[12px] border border-line px-3 py-2 text-sm has-[:checked]:border-accent has-[:checked]:bg-accent/10">
                                <input type="radio" name="mode" value="{{ $mode }}" x-model="mode" class="accent-[var(--c-accent)]"> {{ __('household.modes.'.$mode) }}
                            </label>
                        @endforeach
                    </fieldset>
                    <div x-show="mode !== 'equal'" x-cloak class="grid gap-3 sm:grid-cols-2">
                        @foreach ($members as $u)
                            <div class="space-y-1.5">
                                <label for="sv_{{ $u->public_id }}" class="block text-sm font-medium">{{ $u->name }}
                                    <span class="text-xs text-muted" x-show="mode === 'percent'">{{ __('household.value_labels.percent') }}</span>
                                    <span class="text-xs text-muted" x-show="mode === 'income'">{{ __('household.value_labels.income') }}</span>
                                    <span class="text-xs text-muted" x-show="mode === 'fixed'">{{ __('household.value_labels.fixed') }}</span>
                                </label>
                                <input id="sv_{{ $u->public_id }}" name="values[{{ $u->public_id }}]" inputmode="decimal" value="{{ old('values.'.$u->public_id, $rule['values'][$u->public_id] !== null ? Format::input($rule['values'][$u->public_id]) : '') }}" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                            </div>
                        @endforeach
                    </div>
                    @error('values')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                    @error('values.*')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                    <x-button variant="secondary">{{ __('household.save_rule') }}</x-button>
                </form>
            @else
                <p class="text-sm">{{ __('household.modes.'.$rule['mode']) }}</p>
            @endif
        </x-card>
    </div>
</x-layouts.app>
