@php use App\Modules\Shared\Support\Format; use App\Modules\Planning\Models\RecurringRule; $freqs = collect(RecurringRule::FREQUENCIES)->mapWithKeys(fn ($f) => [$f => __('planning.frequencies.'.$f)])->all(); @endphp
<x-layouts.app :title="__('recurring.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('recurring.title') }}</h1>
            <p class="text-sm text-muted">{{ __('recurring.subtitle') }}</p>
        </div>
        <x-button variant="ghost" :href="route('workspace.planning', $workspace)" icon="chevron-left">{{ __('nav.planning') }}</x-button>
    </x-slot:header>
    @include('planning.partials.readonly')

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($rules as $rule)
                <x-card class="{{ $rule->isPaused() ? 'opacity-60' : '' }}">
                    <div class="flex flex-wrap items-center gap-3">
                        @if ($rule->kind === 'expense')
                            <x-category-dot :category="$rule->category" />
                        @else
                            <span class="flex size-9 items-center justify-center rounded-[12px] {{ $rule->kind === 'income' ? 'bg-accent/15 text-accent' : 'bg-mint/15 text-mint' }}"><x-icon :name="$rule->kind === 'income' ? 'income' : 'piggy'" class="size-[18px]" /></span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">{{ $rule->targetName() }}</p>
                            <p class="text-xs text-muted">
                                {{ __('recurring.kinds.'.$rule->kind) }} · {{ $freqs[$rule->frequency] ?? $rule->frequency }} · {{ __('planning.since', ['date' => Format::date($rule->anchor_date)]) }}
                                @if ($rule->end_date) · {{ __('recurring.until', ['date' => Format::date($rule->end_date)]) }} @endif
                                @if ($rule->isPaused()) · <strong>{{ __('planning.paused') }}</strong> @endif
                                @if ($rule->auto_pay) · <span class="rounded-full bg-mint/15 px-1.5 text-mint">{{ __('recurring.auto_badge') }}</span> @endif
                            </p>
                        </div>
                        <span class="amount font-semibold {{ $rule->kind === 'income' ? 'text-accent' : '' }}">{{ Format::money($rule->amount, $workspace->currency) }}</span>
                        @if ($canEdit && $rule->kind !== 'savings')
                            <div class="flex gap-1">
                                <button type="button" class="rounded-lg p-2 text-muted hover:bg-elevated hover:text-fg" x-data x-on:click="$dispatch('open-sheet', 'rule-{{ $rule->public_id }}')" aria-label="{{ __('common.edit') }}"><x-icon name="edit" class="size-4" /></button>
                                <form method="POST" action="{{ route('workspace.recurring.pause', [$workspace, $rule]) }}">@csrf
                                    <button class="rounded-lg px-2 py-2 text-xs text-muted hover:bg-elevated hover:text-fg">{{ $rule->isPaused() ? __('recurring.resume') : __('recurring.pause') }}</button>
                                </form>
                                <form method="POST" action="{{ route('workspace.recurring.destroy', [$workspace, $rule]) }}">@csrf @method('DELETE')
                                    <button class="rounded-lg p-2 text-muted hover:bg-elevated hover:text-danger" aria-label="{{ __('recurring.cancel') }}"><x-icon name="trash" class="size-4" /></button>
                                </form>
                            </div>
                            @push('sheets')
                                <x-bottom-sheet :name="'rule-'.$rule->public_id" :title="__('recurring.edit')" x-init="@js((session('recurring_conflict')['form'] ?? null) === $rule->public_id) && $nextTick(() => show())">
                                    <form method="POST" action="{{ route('workspace.recurring.update', [$workspace, $rule]) }}" class="space-y-3">
                                        @csrf @method('PUT')
                                        <x-input name="label" :id="'rl_label_'.$rule->public_id" :label="__('recurring.label')" :value="$rule->label" maxlength="80" />
                                        <x-input name="amount" :id="'rl_amount_'.$rule->public_id" inputmode="decimal" :label="__('finance.amount')" :value="$rule->amount" required />
                                        <x-select name="frequency" :id="'rl_freq_'.$rule->public_id" :label="__('planning.frequency')" :value="$rule->frequency" :options="$freqs" />
                                        <x-input name="end_date" :id="'rl_end_'.$rule->public_id" type="date" :label="__('recurring.end_date')" :value="$rule->end_date?->toDateString()" />
                                        <label class="flex min-h-11 items-start gap-2 text-sm"><input type="checkbox" name="auto_pay" value="1" @checked($rule->auto_pay) class="mt-1 size-5 accent-[var(--c-accent)]"> <span>{{ __('recurring.auto_pay') }}<span class="block text-xs text-muted">{{ __('recurring.auto_pay_help') }}</span></span></label>
                                        <p class="text-xs text-muted">{{ __('recurring.future_only') }}</p>
                                        @include('planning.partials.recurring-conflict', ['form' => $rule->public_id])
                                        <x-button class="w-full">{{ __('common.save') }}</x-button>
                                    </form>
                                </x-bottom-sheet>
                            @endpush
                        @elseif ($rule->kind === 'savings')
                            <span class="text-xs text-muted">{{ __('recurring.managed_by_goal') }}</span>
                        @endif
                    </div>
                </x-card>
            @empty
                <x-empty-state icon="repeat" :title="__('recurring.empty_title')" :text="__('recurring.empty_text')" />
            @endforelse
        </div>

        @if ($canEdit)
            <x-card :title="__('recurring.add')" :subtitle="__('recurring.add_hint', ['months' => \App\Modules\Planning\Services\RecurringGenerator::HORIZON_MONTHS])">
                <form method="POST" action="{{ route('workspace.recurring.store', $workspace) }}" class="space-y-3" x-data="{ kind: @js(old('kind', 'expense')) }">
                    @csrf
                    <x-select name="kind" id="rr_kind" :label="__('ledger.type')" :value="old('kind', 'expense')" x-model="kind" :options="['expense' => __('ledger.expense'), 'income' => __('ledger.income')]" />
                    <div x-show="kind === 'expense'">
                        <x-select name="target" id="rr_cat" :label="__('ledger.category')" :options="$categories->mapWithKeys(fn ($c) => [$c->public_id => $c->name])->all()" x-bind:disabled="kind !== 'expense'" />
                    </div>
                    <div x-show="kind === 'income'" x-cloak>
                        <x-select name="target" id="rr_src" :label="__('attributes.income_source')" :options="$sources->mapWithKeys(fn ($s) => [$s->public_id => $s->name])->all()" x-bind:disabled="kind !== 'income'" />
                    </div>
                    <x-input name="label" id="rr_label" :label="__('recurring.label')" :placeholder="__('recurring.label_placeholder')" maxlength="80" />
                    <x-input name="amount" id="rr_amount" inputmode="decimal" :label="__('finance.amount')" required />
                    <x-select name="frequency" id="rr_freq" :label="__('planning.frequency')" value="monthly" :options="$freqs" />
                    <x-input name="anchor_date" id="rr_anchor" type="date" :label="__('recurring.first_date')" :value="now()->toDateString()" required />
                    <x-input name="end_date" id="rr_end" type="date" :label="__('recurring.end_date')" />
                    @if ($workspace->type !== 'personal')
                        <x-select name="member" id="rr_member" :label="__('ledger.member')" :options="['shared' => __('finance.shared')] + $members" value="shared" />
                    @endif
                    <label class="flex min-h-11 items-start gap-2 text-sm"><input type="checkbox" name="auto_pay" value="1"  class="mt-1 size-5 accent-[var(--c-accent)]"> <span>{{ __('recurring.auto_pay') }}<span class="block text-xs text-muted">{{ __('recurring.auto_pay_help') }}</span></span></label>
                    @include('planning.partials.recurring-conflict', ['form' => 'new'])
                    <x-button class="w-full" icon="plus">{{ __('recurring.add') }}</x-button>
                </form>
            </x-card>
        @endif
    </div>
</x-layouts.app>
