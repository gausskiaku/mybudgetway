{{-- One recurring item as a card: full name (wraps), amount, frequency, next date, auto badge. --}}
@php use App\Modules\Shared\Support\Format; @endphp
<x-card class="{{ $rule->isPaused() || ($isEnded ?? false) ? 'opacity-70' : '' }}" data-testid="recurring-card">
    <div class="flex items-start gap-3">
        @if ($rule->kind === 'expense')
            <x-category-dot :category="$rule->category" />
        @else
            <span class="flex size-9 shrink-0 items-center justify-center rounded-[12px] {{ $rule->kind === 'income' ? 'bg-accent/15 text-accent' : 'bg-mint/15 text-mint' }}"><x-icon :name="$rule->kind === 'income' ? 'income' : 'piggy'" class="size-[18px]" /></span>
        @endif
        <div class="min-w-0 flex-1">
            <div class="flex items-start justify-between gap-3">
                <p class="break-words font-medium leading-snug">{{ $rule->targetName() }}</p>
                <span class="amount shrink-0 font-semibold {{ $rule->kind === 'income' ? 'text-accent' : '' }}">{{ Format::money($rule->amount, $workspace->currency) }}</span>
            </div>
            <p class="mt-1 text-xs text-muted">
                {{ __('recurring.kinds.'.$rule->kind) }} · {{ $freqs[$rule->frequency] ?? $rule->frequency }}
            </p>
            <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted">
                @if ($isEnded ?? false)
                    <span>{{ __('recurring.ended_on', ['date' => Format::date($rule->end_date)]) }}</span>
                @elseif ($rule->isPaused())
                    <strong>{{ __('planning.paused') }}</strong>
                @elseif ($next[$rule->id] ?? null)
                    <span data-testid="next-date">{{ __('recurring.next', ['date' => Format::date($next[$rule->id])]) }}</span>
                @endif
                @if (! ($isEnded ?? false) && $rule->end_date) <span>{{ __('recurring.until', ['date' => Format::date($rule->end_date)]) }}</span> @endif
                @if ($rule->auto_pay) <span class="rounded-full bg-mint/15 px-1.5 text-mint">{{ __('recurring.auto_badge') }}</span> @elseif ($rule->ask_confirm) <span class="rounded-full bg-accent/15 px-1.5 text-accent">{{ __('recurring.ask_badge') }}</span> @endif
            </p>
        </div>
    </div>
    @if ($canEdit && $rule->kind !== 'savings' && ! ($isEnded ?? false))
        <div class="mt-3 flex justify-end gap-1 border-t border-line/60 pt-2">
            <button type="button" class="min-h-11 rounded-lg px-3 text-sm text-muted hover:bg-elevated hover:text-fg" x-data x-on:click="$dispatch('open-sheet', 'rule-{{ $rule->public_id }}')"><x-icon name="edit" class="mr-1 inline size-4" />{{ __('common.edit') }}</button>
            <form method="POST" action="{{ route('workspace.recurring.pause', [$workspace, $rule]) }}">@csrf
                <button class="min-h-11 rounded-lg px-3 text-sm text-muted hover:bg-elevated hover:text-fg">{{ $rule->isPaused() ? __('recurring.resume') : __('recurring.pause') }}</button>
            </form>
            <form method="POST" data-confirm="{{ __('recurring.delete_confirm') }}" data-confirm-title="{{ __('recurring.delete_title', ['name' => $rule->targetName()]) }}" action="{{ route('workspace.recurring.destroy', [$workspace, $rule]) }}">@csrf @method('DELETE')
                <button class="min-h-11 rounded-lg px-3 text-muted hover:bg-elevated hover:text-danger" aria-label="{{ __('recurring.cancel') }}"><x-icon name="trash" class="size-4" /></button>
            </form>
        </div>
        @push('sheets')
            <x-bottom-sheet :name="'rule-'.$rule->public_id" :title="__('recurring.edit')" :x-init="((session('recurring_conflict')['form'] ?? null) === $rule->public_id) ? '$nextTick(() => show())' : ''">
                <form method="POST" action="{{ route('workspace.recurring.update', [$workspace, $rule]) }}" class="space-y-3">
                    @csrf @method('PUT')
                    <x-input name="label" :id="'rl_label_'.$rule->public_id" :label="__('recurring.label')" :value="$rule->label" maxlength="80" />
                    <x-input name="amount" :id="'rl_amount_'.$rule->public_id" inputmode="decimal" :label="__('finance.amount')" :value="Format::input($rule->amount)" required />
                    <x-select name="frequency" :id="'rl_freq_'.$rule->public_id" :label="__('planning.frequency')" :value="$rule->frequency" :options="$freqs" />
                    <x-input name="end_date" :id="'rl_end_'.$rule->public_id" type="date" :label="__('recurring.end_date')" :value="$rule->end_date?->toDateString()" />
                    <x-select name="mode" :id="'rl_mode_'.$rule->public_id" :label="__('planning.fixed.label')" :value="\App\Modules\Planning\Services\FixedExpenses::modeOf($rule)" :options="['manual' => __('planning.fixed.modes.manual'), 'ask' => __('planning.fixed.modes.ask'), 'auto' => __('planning.fixed.modes.auto')]" :hint="__('planning.fixed.hint')" />
                    @if ($rule->kind === 'expense' && $workspace->type !== 'personal' && \App\Modules\Shared\Support\Installed::settlement())
                        <x-select name="paid_by" :id="'rl_paid_by_'.$rule->public_id" :label="__('household.settlement.usual_payer')" :placeholder="__('household.settlement.payer_recorder')" :value="$rule->payer?->public_id" :options="$members" :hint="__('household.settlement.usual_payer_hint')" />
                    @endif
                    <p class="text-xs text-muted">{{ __('recurring.future_only') }}</p>
                    @include('planning.partials.recurring-conflict', ['form' => $rule->public_id])
                    <x-button class="w-full">{{ __('common.save') }}</x-button>
                </form>
            </x-bottom-sheet>
        @endpush
    @elseif ($rule->kind === 'savings')
        <p class="mt-2 text-xs text-muted">{{ __('recurring.managed_by_goal') }}</p>
    @endif
</x-card>
