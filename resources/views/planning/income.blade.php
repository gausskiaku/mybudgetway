@php use App\Modules\Shared\Support\Format; use App\Modules\Planning\Models\IncomeSource; @endphp
<x-layouts.app :title="__('planning.income_title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('planning.income_title') }}</h1>
            <p class="text-sm text-muted">{{ __('planning.income_question') }}</p>
        </div>
        <x-button variant="ghost" :href="route('workspace.planning', $workspace)" icon="chevron-left">{{ __('nav.planning') }}</x-button>
    </x-slot:header>
    @error('income')<p class="mb-4 rounded-[12px] bg-warning/15 px-3 py-2 text-sm text-warning" role="alert">{{ $message }}</p>@enderror

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($sources as $source)
                <x-card>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold">{{ $source->name }} @unless ($source->active)<span class="text-xs text-muted">({{ __('planning.inactive') }})</span>@endunless</p>
                            <p class="text-xs text-muted">{{ __('planning.frequencies.'.$source->frequency) }} @if ($workspace->type !== 'personal') · {{ $source->member?->name ?? __('finance.shared') }} @endif</p>
                            @foreach ($rules[$source->id] ?? [] as $rule)
                                <p class="mt-1 text-sm"><span class="amount">{{ Format::money($rule->amount, $workspace->currency) }}</span> · {{ __('planning.frequencies.'.$rule->frequency) }} · {{ __('planning.since', ['date' => Format::date($rule->anchor_date)]) }} @if ($rule->isPaused())<span class="text-muted">({{ __('planning.paused') }})</span>@endif</p>
                            @endforeach
                        </div>
                        @if ($canEdit)
                            <form method="POST" action="{{ route('workspace.income.update', [$workspace, $source]) }}" class="flex flex-wrap items-end gap-2">
                                @csrf @method('PUT')
                                <x-input name="name" :id="'src_name_'.$source->public_id" :label="__('workspaces.fields.name')" :value="$source->name" class="w-44" :bag="'income_'.$source->public_id" />
                                @if ($workspace->type !== 'personal')<x-select name="member" :id="'src_member_'.$source->public_id" :label="__('planning.responsible')" :value="$source->member?->public_id" :placeholder="__('finance.shared')" :options="$members" class="w-40" />@endif

                                <x-button size="sm" variant="secondary">{{ __('common.save') }}</x-button>
                            </form>
                        @endif
                    </div>
                    @if ($source->archived_from)
                        <p class="mt-2 text-xs text-muted">{{ __('planning.archived_since', ['month' => Format::month($source->archived_from)]) }}</p>
                    @endif
                    @if ($canEdit)
                        @php
                            $sid = $source->public_id;
                        @endphp
                        @if (($nextPays[$source->id] ?? collect())->isNotEmpty())
                            <p class="mt-2 text-xs text-muted" data-testid="next-pays">{{ __('planning.pay.next', ['dates' => $nextPays[$source->id]->map(fn ($d) => $d->locale(app()->getLocale())->isoFormat('ddd D MMM'))->join(' · ')]) }}</p>
                        @endif
                        <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-line pt-3" data-testid="income-actions">
                            @unless (isset($resume[$source->id]))
                                <x-button type="button" size="sm" variant="secondary" icon="calendar" x-data x-on:click="$dispatch('open-sheet', 'schedule-{{ $sid }}')" data-testid="income-schedule">{{ __('planning.pay.change') }}</x-button>
                            @endunless
                            @if (isset($resume[$source->id]))
                                <x-button type="button" size="sm" variant="secondary" icon="repeat" x-data x-on:click="$dispatch('open-sheet', 'restore-{{ $sid }}')" data-testid="income-restore">{{ __('planning.restore') }}</x-button>
                            @endif
                            {{-- Archive and Delete live apart, in "More", each with its own confirmation. --}}
                            <details class="relative ml-auto" data-testid="income-more">
                                <summary class="flex min-h-11 cursor-pointer list-none items-center gap-1 rounded-[12px] px-3 text-sm text-muted hover:bg-elevated">{{ __('common.more') }} <x-icon name="chevron-down" class="size-4" /></summary>
                                <div class="absolute right-0 z-20 mt-1 w-56 space-y-1 rounded-[12px] border border-line bg-surface p-1 shadow-lg">
                                    @unless (isset($resume[$source->id]))
                                        <button type="button" x-data x-on:click="$dispatch('open-sheet', 'archive-{{ $sid }}')" class="flex min-h-11 w-full items-center gap-2 rounded-[10px] px-3 text-left text-sm hover:bg-elevated" data-testid="income-archive"><x-icon name="lock" class="size-4" /> {{ __('planning.archive') }}…</button>
                                    @endunless
                                    <button type="button" x-data x-on:click="$dispatch('open-sheet', 'delete-{{ $sid }}')" class="flex min-h-11 w-full items-center gap-2 rounded-[10px] px-3 text-left text-sm text-danger hover:bg-danger/10" data-testid="income-delete"><x-icon name="trash" class="size-4" /> {{ __('planning.delete') }}…</button>
                                </div>
                            </details>
                        </div>
                        @push('sheets')
                            @unless (isset($resume[$source->id]))
                                @php
                                    $lastRule = ($rules[$source->id] ?? collect())->sortBy('id')->last();
                                @endphp
                                <x-bottom-sheet :name="'schedule-'.$sid" :title="__('planning.pay.title', ['name' => $source->name])" :x-init="($errors->getBag('schedule_'.$sid)->any()) ? '$nextTick(() => show())' : ''">
                                    <form method="POST" action="{{ route('workspace.income.schedule', [$workspace, $source]) }}" class="space-y-3" x-data="payDates" x-on:input="refresh()" x-on:change="refresh()" data-testid="schedule-form">
                                        @csrf @method('PUT')
                                        <x-select name="frequency" :id="'src_freq_'.$sid" :label="__('planning.frequency')" :value="$lastRule?->frequency ?? 'monthly'" :options="collect(\App\Modules\Planning\Models\RecurringRule::FREQUENCIES)->mapWithKeys(fn ($f) => [$f => __('planning.frequencies.'.$f)])->all()" />
                                        <x-input name="next_date" :id="'src_next_'.$sid" type="date" :min="now()->toDateString()" :label="__('planning.pay.next_date')" :value="($nextPays[$source->id] ?? collect())->first()?->toDateString() ?? now()->toDateString()" :hint="__('planning.pay.next_hint')" required :bag="'schedule_'.$sid" />
                                        <div x-show="twice" x-cloak><x-input name="second_day" :id="'src_second_'.$sid" type="number" min="1" max="31" :label="__('planning.pay.second_day')" :value="$lastRule?->second_day" :hint="__('planning.pay.second_hint')" :bag="'schedule_'.$sid" /></div>
                                        <p class="rounded-[12px] bg-elevated px-3 py-2 text-xs" x-show="text" x-cloak data-testid="pay-preview"><span class="block font-semibold" x-text="text"></span><span class="block text-muted" x-text="next"></span></p>
                                        <x-input name="amount" :id="'src_amount_'.$sid" inputmode="decimal" :label="__('planning.amount_per_payment').' ('.$workspace->currency.')'" :value="Format::input($lastRule?->amount)" required :bag="'schedule_'.$sid" />
                                        <p class="text-xs text-muted">{{ __('planning.pay.help') }}</p>
                                        <x-button class="w-full">{{ __('common.save') }}</x-button>
                                    </form>
                                </x-bottom-sheet>
                            @endunless
                            @if (isset($resume[$source->id]))
                                <x-bottom-sheet :name="'restore-'.$sid" :title="__('planning.restore_title', ['name' => $source->name])" :x-init="($errors->getBag('restore_'.$sid)->any()) ? '$nextTick(() => show())' : ''">
                                    <form method="POST" action="{{ route('workspace.income.restore', [$workspace, $source]) }}" class="space-y-3" data-testid="restore-form">
                                        @csrf
                                        <x-input name="month" :id="'src_resume_'.$sid" type="month" :label="__('planning.resume_from')" :value="$resume[$source->id]['month']" required :bag="'restore_'.$sid" />
                                        <x-input name="amount" :id="'src_resume_amount_'.$sid" inputmode="decimal" :label="__('planning.amount_per_payment').' ('.$workspace->currency.')'" :value="Format::input($resume[$source->id]['amount'] ?: null)" required :bag="'restore_'.$sid" />
                                        <p class="text-sm text-muted">{{ __('planning.restore_consequence') }}</p>
                                        <x-button class="w-full" icon="repeat">{{ __('planning.restore_confirm') }}</x-button>
                                    </form>
                                </x-bottom-sheet>
                            @else
                                <x-bottom-sheet :name="'archive-'.$sid" :title="__('planning.archive_title', ['name' => $source->name])">
                                    <form method="POST" action="{{ route('workspace.income.archive', [$workspace, $source]) }}" class="space-y-3" data-testid="archive-form">
                                        @csrf
                                        <x-input name="month" :id="'src_arch_'.$sid" type="month" :label="__('planning.archive_from')" :value="now()->addMonth()->format('Y-m')" required :bag="'archive_'.$sid" />
                                        <ul class="list-disc space-y-1 pl-5 text-sm text-muted">
                                            <li>{{ __('planning.archive_consequence_1') }}</li>
                                            <li>{{ __('planning.archive_consequence_2') }}</li>
                                            <li>{{ __('planning.archive_consequence_3') }}</li>
                                        </ul>
                                        <x-button class="w-full" variant="secondary" icon="lock">{{ __('planning.archive_confirm') }}</x-button>
                                    </form>
                                </x-bottom-sheet>
                            @endif
                            <x-bottom-sheet :name="'delete-'.$sid" :title="__('planning.delete_income_title', ['name' => $source->name])">
                                <form method="POST" action="{{ route('workspace.income.destroy', [$workspace, $source]) }}" class="space-y-3" data-testid="delete-income-form">
                                    @csrf @method('DELETE')
                                    <ul class="list-disc space-y-1 pl-5 text-sm text-muted">
                                        <li>{{ __('planning.delete_income_consequence_1') }}</li>
                                        <li>{{ __('planning.delete_income_consequence_2') }}</li>
                                    </ul>
                                    <x-button class="w-full" variant="danger" icon="trash">{{ __('planning.delete_income_confirm') }}</x-button>
                                </form>
                            </x-bottom-sheet>
                        @endpush
                    @endif
                </x-card>
            @empty
                <x-empty-state icon="income" :title="__('planning.no_income')" :text="__('planning.no_income_text')" />
            @endforelse
        </div>

        @if ($canEdit)
            <x-card :title="__('planning.add_income')" :subtitle="__('planning.add_income_hint')">
                <form method="POST" action="{{ route('workspace.income.store', $workspace) }}" class="space-y-3" x-data="payDates" x-on:input="refresh()" x-on:change="refresh()">
                    @csrf
                    <x-input name="name" id="new_income_name" :label="__('workspaces.fields.name')" :placeholder="__('planning.income_name_placeholder')" required maxlength="60" bag="newIncome" />
                    <x-select name="frequency" id="new_income_frequency" :label="__('planning.frequency')" value="monthly" :options="collect(IncomeSource::FREQUENCIES)->mapWithKeys(fn ($f) => [$f => __('planning.frequencies.'.$f)])->all()" />
                    <x-input name="amount" id="new_income_amount" inputmode="decimal" :label="__('planning.amount_per_payment')" bag="newIncome" />
                    <x-input name="anchor_date" id="new_income_date" type="date" :label="__('planning.first_payment_date')" :value="now()->toDateString()" :hint="__('planning.first_payment_hint')" bag="newIncome" />
                    <div x-show="twice" x-cloak><x-input name="second_day" id="new_income_second" type="number" min="1" max="31" :label="__('planning.pay.second_day')"  :hint="__('planning.pay.second_hint')" bag="newIncome" /></div>
                    <p class="rounded-[12px] bg-elevated px-3 py-2 text-xs" x-show="text" x-cloak data-testid="pay-preview"><span class="block font-semibold" x-text="text"></span><span class="block text-muted" x-text="next"></span></p>
                    @if ($workspace->type !== 'personal')
                        <x-select name="member" id="new_income_member" :label="__('planning.responsible')" :placeholder="__('finance.shared')" :options="$members" :value="auth()->user()->public_id" />
                    @endif
                    <x-button class="w-full" icon="plus">{{ __('planning.add_income') }}</x-button>
                </form>
            </x-card>
        @endif
    </div>
</x-layouts.app>
