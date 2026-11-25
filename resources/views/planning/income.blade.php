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
                                <x-input name="name" :id="'src_name_'.$source->public_id" :label="__('workspaces.fields.name')" :value="$source->name" class="w-44" />
                                @if ($workspace->type !== 'personal')<x-select name="member" :id="'src_member_'.$source->public_id" :label="__('planning.responsible')" :value="$source->member?->public_id" :placeholder="__('finance.shared')" :options="$members" class="w-40" />@endif
                                <label class="flex h-11 items-center gap-2 text-sm"><input type="checkbox" name="active" value="1" class="accent-[var(--c-accent)]" @checked($source->active)> {{ __('planning.active') }}</label>
                                <x-button size="sm" variant="secondary">{{ __('common.save') }}</x-button>
                            </form>
                        @endif
                    </div>
                    @if ($source->archived_from)
                        <p class="mt-2 text-xs text-muted">{{ __('planning.archived_since', ['month' => Format::month($source->archived_from)]) }}</p>
                    @endif
                    @if ($canEdit)
                        <div class="mt-3 flex flex-wrap items-end gap-2 border-t border-line pt-3" data-testid="income-actions">
                            @if ($source->archived_from)
                                <form method="POST" action="{{ route('workspace.income.restore', [$workspace, $source]) }}">@csrf <x-button size="sm" variant="ghost">{{ __('planning.restore') }}</x-button></form>
                            @else
                                <form method="POST" action="{{ route('workspace.income.archive', [$workspace, $source]) }}" class="flex items-end gap-2">
                                    @csrf
                                    <x-input name="month" :id="'src_arch_'.$source->public_id" type="month" :label="__('planning.archive_from')" :value="now()->addMonth()->format('Y-m')" class="w-40" required />
                                    <x-button size="sm" variant="ghost" icon="lock">{{ __('planning.archive') }}</x-button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('workspace.income.destroy', [$workspace, $source]) }}" x-data x-on:submit="if (! confirm(@js(__('planning.delete').' — '.$source->name))) $event.preventDefault()">
                                @csrf @method('DELETE')
                                <x-button size="sm" variant="danger" icon="trash">{{ __('planning.delete') }}</x-button>
                            </form>
                        </div>
                    @endif
                </x-card>
            @empty
                <x-empty-state icon="income" :title="__('planning.no_income')" :text="__('planning.no_income_text')" />
            @endforelse
        </div>

        @if ($canEdit)
            <x-card :title="__('planning.add_income')" :subtitle="__('planning.add_income_hint')">
                <form method="POST" action="{{ route('workspace.income.store', $workspace) }}" class="space-y-3">
                    @csrf
                    <x-input name="name" id="new_income_name" :label="__('workspaces.fields.name')" :placeholder="__('planning.income_name_placeholder')" required maxlength="60" />
                    <x-select name="frequency" id="new_income_frequency" :label="__('planning.frequency')" value="monthly" :options="collect(IncomeSource::FREQUENCIES)->mapWithKeys(fn ($f) => [$f => __('planning.frequencies.'.$f)])->all()" />
                    <x-input name="amount" id="new_income_amount" inputmode="decimal" :label="__('planning.amount_per_payment')" />
                    <x-input name="anchor_date" id="new_income_date" type="date" :label="__('planning.first_payment_date')" :value="now()->toDateString()" :hint="__('planning.first_payment_hint')" />
                    @if ($workspace->type !== 'personal')
                        <x-select name="member" id="new_income_member" :label="__('planning.responsible')" :placeholder="__('finance.shared')" :options="$members" :value="auth()->user()->public_id" />
                    @endif
                    <x-button class="w-full" icon="plus">{{ __('planning.add_income') }}</x-button>
                </form>
            </x-card>
        @endif
    </div>
</x-layouts.app>
