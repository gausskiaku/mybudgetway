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
        <div class="space-y-3 lg:col-span-2" x-data="{ tab: 'active' }">
            {{-- Active / Ended: ended items stay out of the way. --}}
            <div class="flex gap-2" role="tablist" aria-label="{{ __('recurring.title') }}">
                <button type="button" role="tab" x-on:click="tab = 'active'" x-bind:aria-selected="tab === 'active'" data-testid="tab-active"
                        class="min-h-11 rounded-full border border-line px-4 text-sm aria-selected:border-accent aria-selected:bg-accent/10">{{ __('recurring.tab_active') }} ({{ $rules->count() }})</button>
                <button type="button" role="tab" x-on:click="tab = 'ended'" x-bind:aria-selected="tab === 'ended'" data-testid="tab-ended"
                        class="min-h-11 rounded-full border border-line px-4 text-sm aria-selected:border-accent aria-selected:bg-accent/10">{{ __('recurring.tab_ended') }} ({{ $ended->count() }})</button>
            </div>
            <div class="space-y-3" x-show="tab === 'active'" role="tabpanel">
                @forelse ($rules as $rule)
                    @include('planning.partials.recurring-card', ['rule' => $rule])
                @empty
                    <x-empty-state icon="repeat" :title="__('recurring.empty_title')" :text="__('recurring.empty_text')" />
                @endforelse
            </div>
            <div class="space-y-3" x-show="tab === 'ended'" x-cloak role="tabpanel" data-testid="ended-panel">
                @forelse ($ended as $rule)
                    @include('planning.partials.recurring-card', ['rule' => $rule, 'isEnded' => true])
                @empty
                    <p class="text-sm text-muted">{{ __('recurring.no_ended') }}</p>
                @endforelse
            </div>
        </div>

        @if ($canEdit)
            <x-card :title="__('recurring.add')" :subtitle="__('recurring.add_hint', ['months' => \App\Modules\Planning\Services\RecurringGenerator::HORIZON_MONTHS])">
                <form method="POST" action="{{ route('workspace.recurring.store', $workspace) }}" class="space-y-3" x-data="{ kind: @js(old('kind', 'expense')), freq: @js(old('frequency', 'monthly')) }">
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
                    <x-select name="frequency" id="rr_freq" :label="__('planning.frequency')" value="monthly" :options="$freqs" x-model="freq" />
                    {{-- A yearly bill is spread with a monthly provision by default. --}}
                    <div x-show="kind === 'expense' && freq === 'annual'" x-cloak>
                        <input type="hidden" name="spread" value="0">
                        <label class="flex min-h-11 items-start gap-2 text-sm" data-testid="spread-option"><input type="checkbox" name="spread" value="1" checked class="mt-1 size-5 accent-[var(--c-accent)]"> <span>{{ __('recurring.spread') }}<span class="block text-xs text-muted">{{ __('recurring.spread_help') }}</span></span></label>
                    </div>
                    <x-input name="anchor_date" id="rr_anchor" type="date" :label="__('recurring.first_date')" :value="now()->toDateString()" required />
                    <x-input name="end_date" id="rr_end" type="date" :label="__('recurring.end_date')" />
                    @if ($workspace->type !== 'personal')
                        <x-select name="member" id="rr_member" :label="__('ledger.member')" :options="['shared' => __('finance.shared')] + $members" value="shared" />
                    @endif
                    @if ($workspace->type !== 'personal' && \App\Modules\Shared\Support\Installed::settlement())
                        <div x-show="kind === 'expense'"><x-select name="paid_by" id="rr_paid_by" :label="__('household.settlement.usual_payer')" :placeholder="__('household.settlement.payer_recorder')" :options="$members" :hint="__('household.settlement.usual_payer_hint')" /></div>
                    @endif
                    <x-select name="mode" id="rr_mode" :label="__('planning.fixed.label')" value="ask" :options="['manual' => __('planning.fixed.modes.manual'), 'ask' => __('planning.fixed.modes.ask'), 'auto' => __('planning.fixed.modes.auto')]" :hint="__('planning.fixed.hint')" />
                    @include('planning.partials.recurring-conflict', ['form' => 'new'])
                    <x-button class="w-full" icon="plus">{{ __('recurring.add') }}</x-button>
                </form>
            </x-card>
        @endif
    </div>
</x-layouts.app>
