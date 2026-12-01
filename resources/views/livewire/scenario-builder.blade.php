@php
    use App\Modules\Shared\Support\Format;
    $cur = $workspace->currency;
    $deltaEnd = \Brick\Math\BigDecimal::of($cmp['delta_end']);
@endphp
<div class="space-y-6">
    {{-- Scenario settings --}}
    <x-card>
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="space-y-1.5 sm:col-span-1">
                <label for="sc_name" class="block text-sm font-medium">{{ __('workspaces.fields.name') }}</label>
                <input id="sc_name" wire:model.live.debounce.600ms="name" @disabled(! $canEdit) maxlength="80" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
            </div>
            <div class="space-y-1.5">
                <label for="sc_start" class="block text-sm font-medium">{{ __('scenarios.start_month') }}</label>
                <input id="sc_start" type="month" wire:model.live="startMonth" @disabled(! $canEdit) class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
            </div>
            <div class="space-y-1.5">
                <label for="sc_horizon" class="block text-sm font-medium">{{ __('scenarios.horizon') }}</label>
                <select id="sc_horizon" wire:model.live="horizon" @disabled(! $canEdit) class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                    @foreach (\App\Modules\Scenarios\Models\Scenario::HORIZONS as $h)
                        <option value="{{ $h }}">{{ trans_choice('scenarios.months', $h, ['count' => $h]) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <p class="mt-3 flex items-start gap-2 text-xs text-muted"><x-icon name="info" class="size-4 shrink-0" /> {{ __('scenarios.isolated') }}</p>
    </x-card>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Results --}}
        <x-card class="min-w-0 lg:col-span-2" :title="__('scenarios.result_title')">
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4 [&>*]:min-w-0 [&>*]:break-words">
                <div><p class="text-xs text-muted">{{ __('scenarios.end_balance_now') }}</p><x-amount :value="$cmp['base_end']" :currency="$cur" size="sm" :show-label="false" /></div>
                <div><p class="text-xs text-muted">{{ __('scenarios.end_balance_scenario') }}</p><x-amount :value="$cmp['scenario_end']" :currency="$cur" size="sm" :show-label="false" /></div>
                <div><p class="text-xs text-muted">{{ __('scenarios.difference') }}</p><x-amount :value="$cmp['delta_end']" :currency="$cur" size="sm" :label="$deltaEnd->isNegative() ? __('scenarios.worse') : ($deltaEnd->isPositive() ? __('scenarios.better') : __('scenarios.same'))" /></div>
                <div>
                    <p class="text-xs text-muted">{{ __('scenarios.lowest_point') }}</p>
                    @if ($cmp['scenario_lowest'])
                        <x-amount :value="$cmp['scenario_lowest']['amount']" :currency="$cur" size="sm" :show-label="false" />
                        <p class="text-xs capitalize text-muted">{{ Format::month($cmp['scenario_lowest']['month'].'-01') }}</p>
                    @endif
                </div>
            </div>
            <p class="mt-3 text-sm">
                @if ($cmp['scenario_first_deficit'])
                    <span class="text-danger">{{ __('scenarios.first_deficit', ['month' => Format::month($cmp['scenario_first_deficit'].'-01')]) }}</span>
                @else
                    <span class="text-accent">{{ __('scenarios.no_deficit') }}</span>
                @endif
                @if ($cmp['base_first_deficit'] && $cmp['base_first_deficit'] !== $cmp['scenario_first_deficit'])
                    <span class="text-muted">· {{ __('scenarios.base_first_deficit', ['month' => Format::month($cmp['base_first_deficit'].'-01')]) }}</span>
                @endif
            </p>
            @foreach ($cmp['goals'] as $g)
                <p class="mt-1 text-sm text-muted">{{ __('scenarios.goal_date', [
                    'goal' => $g['name'],
                    'base' => $g['base'] ? Format::month($g['base'].'-01') : '—',
                    'scenario' => $g['scenario'] ? Format::month($g['scenario'].'-01') : '—',
                ]) }}</p>
            @endforeach

            <div class="mt-4 h-64">
                <canvas data-chart='@json($chart)' role="img" aria-label="{{ __('scenarios.chart_aria') }}"></canvas>
            </div>

            {{-- Phones: one card per month (no wide table). --}}
            <ul class="mt-4 space-y-2 sm:hidden" data-testid="scenario-month-cards">
                @foreach ($cmp['rows'] as $r)
                    <li class="rounded-[12px] border border-line bg-surface px-3 py-2 text-sm">
                        <p class="font-medium capitalize">{{ Format::month($r['month'].'-01') }}</p>
                        <dl class="mt-1 grid grid-cols-2 gap-x-3 gap-y-0.5 text-xs">
                            <dt class="text-muted">{{ __('scenarios.result_now') }}</dt><dd class="amount text-right text-muted">{{ Format::number($r['base_result']) }}</dd>
                            <dt class="text-muted">{{ __('scenarios.result_scenario') }}</dt><dd class="amount text-right">{{ Format::number($r['scenario_result']) }}</dd>
                            <dt class="text-muted">{{ __('scenarios.closing_now') }}</dt><dd class="amount text-right text-muted">{{ Format::number($r['base_closing']) }}</dd>
                            <dt class="text-muted">{{ __('scenarios.closing_scenario') }}</dt><dd class="amount text-right font-semibold {{ str_starts_with($r['scenario_closing'], '-') ? 'text-danger' : '' }}">{{ Format::number($r['scenario_closing']) }}</dd>
                        </dl>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4 hidden overflow-x-auto sm:block">
                <table class="w-full min-w-[520px] text-sm">
                    <thead class="text-left text-xs text-muted">
                        <tr><th class="py-1.5">{{ __('scenarios.month') }}</th><th class="py-1.5 text-right">{{ __('scenarios.result_now') }}</th><th class="py-1.5 text-right">{{ __('scenarios.result_scenario') }}</th><th class="py-1.5 text-right">{{ __('scenarios.closing_now') }}</th><th class="py-1.5 text-right">{{ __('scenarios.closing_scenario') }}</th></tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($cmp['rows'] as $r)
                            <tr>
                                <td class="py-1.5 capitalize">{{ Format::month($r['month'].'-01', true) }}</td>
                                <td class="amount py-1.5 text-right text-muted">{{ Format::number($r['base_result']) }}</td>
                                <td class="amount py-1.5 text-right">{{ Format::number($r['scenario_result']) }}</td>
                                <td class="amount py-1.5 text-right text-muted {{ str_starts_with($r['base_closing'], '-') ? 'text-danger/70' : '' }}">{{ Format::number($r['base_closing']) }}</td>
                                <td class="amount py-1.5 text-right font-semibold {{ str_starts_with($r['scenario_closing'], '-') ? 'text-danger' : '' }}">{{ Format::number($r['scenario_closing']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-muted">{{ __('scenarios.simulated_note') }}</p>
        </x-card>

        {{-- Changes --}}
        <div class="space-y-6">
            <x-card :title="__('scenarios.changes')">
                @forelse ($scenario->changes as $change)
                    <div class="mb-3 rounded-[12px] bg-surface p-3 text-sm" wire:key="change-{{ $change->public_id }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate font-medium">{{ in_array($change->target_type, ['new_expense', 'new_income'], true) ? $change->new_line_name : ($names[$change->target_type][$change->target_id] ?? '—') }}</p>
                                <p class="text-xs text-muted">{{ __('scenarios.targets.'.$change->target_type) }} · {{ __('scenarios.modes.'.$change->mode) }}
                                    · {{ $change->one_time ? __('scenarios.once_in', ['month' => Format::month($change->start_month)]) : __('scenarios.from_month', ['month' => Format::month($change->start_month)]) }}
                                    @if ($change->end_month) {{ __('scenarios.to_month', ['month' => Format::month($change->end_month)]) }} @endif
                                </p>
                            </div>
                            @if ($canEdit)
                                <button type="button" wire:click="removeChange('{{ $change->public_id }}')" class="inline-flex size-11 items-center justify-center text-muted hover:text-danger" aria-label="{{ __('common.delete') }}"><x-icon name="x" class="size-4" /></button>
                            @endif
                        </div>
                        <div class="mt-2 flex items-center gap-2">
                            <label class="sr-only" for="amt_{{ $change->public_id }}">{{ __('finance.amount') }}</label>
                            <input id="amt_{{ $change->public_id }}" value="{{ \App\Modules\Shared\Support\Format::input($change->amount) }}" inputmode="decimal" @disabled(! $canEdit)
                                   wire:change="updateAmount('{{ $change->public_id }}', $event.target.value)"
                                   wire:keyup.debounce.500ms="updateAmount('{{ $change->public_id }}', $event.target.value)"
                                   class="amount h-9 w-32 rounded-[10px] border border-line bg-card px-2 text-right">
                            <span class="text-xs text-muted">{{ $change->mode === 'percent' ? '%' : $workspace->currency }}</span>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-muted">{{ __('scenarios.no_changes') }}</p>
                @endforelse
            </x-card>

            @if ($canEdit)
                <x-card :title="__('scenarios.add_change')">
                    <form wire:submit="addChange" class="space-y-3">
                        <div class="space-y-1.5">
                            <label for="ch_type" class="block text-sm font-medium">{{ __('scenarios.what') }}</label>
                            <select id="ch_type" wire:model.live="targetType" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                                @foreach (\App\Modules\Scenarios\Models\ScenarioChange::TARGETS as $t)
                                    <option value="{{ $t }}">{{ __('scenarios.targets.'.$t) }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if (in_array($targetType, ['new_expense', 'new_income'], true))
                            <div class="space-y-1.5">
                                <label for="ch_name" class="block text-sm font-medium">{{ __('scenarios.line_name') }}</label>
                                <input id="ch_name" wire:model="newLineName" maxlength="60" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                                @error('newLineName')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                            </div>
                        @else
                            @php
                                $options = match ($targetType) { 'income_source' => $sources, 'goal' => $goals, default => $categories };
                            @endphp
                            <div class="space-y-1.5">
                                <label for="ch_target" class="block text-sm font-medium">{{ __('scenarios.line') }}</label>
                                <select id="ch_target" wire:model="target" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                                    <option value="">—</option>
                                    @foreach ($options as $o)
                                        <option value="{{ $o->public_id }}">{{ $o->name }}</option>
                                    @endforeach
                                </select>
                                @error('target')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <div class="space-y-1.5">
                                <label for="ch_mode" class="block text-sm font-medium">{{ __('scenarios.how') }}</label>
                                <select id="ch_mode" wire:model.live="mode" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                                    @foreach (\App\Modules\Scenarios\Models\ScenarioChange::MODES as $m)
                                        <option value="{{ $m }}">{{ __('scenarios.modes.'.$m) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="space-y-1.5">
                            <label for="ch_amount" class="block text-sm font-medium">{{ $mode === 'percent' && ! in_array($targetType, ['new_expense', 'new_income'], true) ? __('scenarios.percent') : __('finance.amount') }}</label>
                            <input id="ch_amount" wire:model="amount" inputmode="decimal" class="amount block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                            @error('amount')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                        </div>
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="oneTime" class="accent-[var(--c-accent)]"> {{ __('scenarios.one_time') }}</label>
                        <div class="grid grid-cols-2 gap-2">
                            <div class="space-y-1.5">
                                <label for="ch_start" class="block text-sm font-medium">{{ $oneTime ? __('scenarios.in_month') : __('scenarios.from') }}</label>
                                <input id="ch_start" type="month" wire:model="changeStart" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-2">
                            </div>
                            @unless ($oneTime)
                                <div class="space-y-1.5">
                                    <label for="ch_end" class="block text-sm font-medium">{{ __('scenarios.until_optional') }}</label>
                                    <input id="ch_end" type="month" wire:model="changeEnd" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-2">
                                </div>
                            @endunless
                        </div>
                        <x-button class="w-full" icon="plus">{{ __('scenarios.add_change') }}</x-button>
                    </form>
                </x-card>
            @endif
        </div>
    </div>
</div>
