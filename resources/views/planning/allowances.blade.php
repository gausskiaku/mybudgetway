@php use App\Modules\Planning\Models\AllowanceLink; use App\Modules\Planning\Services\AllowanceService; use App\Modules\Shared\Support\Format; @endphp
<x-layouts.app :title="__('allowance.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('allowance.title') }}</h1>
            <p class="text-sm text-muted">{{ __('allowance.subtitle') }}</p>
        </div>
        <x-button variant="ghost" :href="route('workspace.planning', $workspace)" icon="chevron-left">{{ __('nav.planning') }}</x-button>
    </x-slot:header>

    @if ($workspace->type === 'personal')
        <x-empty-state icon="users" :title="__('allowance.household_only')" :text="__('allowance.household_only_text')" />
    @else
        <p class="mb-4 flex items-start gap-2 rounded-[12px] bg-elevated px-3 py-2.5 text-sm text-muted"><x-icon name="lock" class="mt-0.5 size-4 shrink-0" /> {{ __('allowance.consent_notice') }}</p>
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-3 lg:col-span-2">
                @forelse ($links as $link)
                    @php($amount = $planned[$link->category_id.'-'.$link->member_id] ?? null)
                    <x-card data-allowance="{{ $link->status }}">
                        <div class="flex flex-wrap items-center gap-3">
                            <x-category-dot :category="$link->category" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-semibold">{{ $link->member->name }}</p>
                                <p class="text-xs text-muted">{{ $link->category->name }} · {{ __('allowance.status.'.$link->status) }}</p>
                            </div>
                            @if ($canEdit || $link->member_id === auth()->id())
                                <form method="POST" data-confirm="{{ __('common.dialog.irreversible') }}" action="{{ route('workspace.allowances.destroy', [$workspace, $link->public_id]) }}">@csrf @method('DELETE')
                                    <x-button variant="ghost" size="sm">{{ $link->status === AllowanceLink::ACTIVE ? __('allowance.unlink') : __('allowance.withdraw') }}</x-button>
                                </form>
                            @endif
                        </div>
                        @if ($link->status === AllowanceLink::ACTIVE && $amount !== null)
                            <p class="mt-3 text-sm" data-testid="allowance-amounts">
                                {{ __('allowance.this_month') }}: <span class="amount font-medium">{{ Format::money($amount, $workspace->currency) }}</span>
                                @if ($link->personal && $link->personal->currency !== $workspace->currency)
                                    → <span class="amount font-medium">{{ Format::money(AllowanceService::toPersonal($amount, (string) $link->exchange_rate), $link->personal->currency) }}</span>
                                    <span class="text-xs text-muted">({{ __('allowance.rate_label', ['from' => $workspace->currency, 'rate' => rtrim(rtrim((string) $link->exchange_rate, '0'), '.'), 'to' => $link->personal->currency]) }})</span>
                                @endif
                            </p>
                        @endif
                        @if ($canEdit && in_array($link->id, $notRecurring, true) && $amount !== null)
                            {{-- Planned only for some months (e.g. until December): continue every month. --}}
                            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-[12px] border border-warning/40 bg-warning/10 px-3 py-2 text-sm" data-testid="allowance-extend">
                                <span>{{ __('allowance.not_recurring') }}</span>
                                <form method="POST" action="{{ route('workspace.allowances.extend', [$workspace, $link->public_id]) }}">@csrf
                                    <x-button size="sm" variant="secondary" icon="repeat">{{ __('allowance.extend_monthly') }}</x-button>
                                </form>
                            </div>
                        @endif
                        @if ($canEdit && $link->status !== AllowanceLink::DECLINED)
                            <form method="POST" action="{{ route('workspace.allowances.plan', [$workspace, $link->public_id]) }}" class="mt-4 grid gap-3 sm:grid-cols-4 sm:items-end">
                                @csrf @method('PUT')
                                <x-input name="month" :id="'al_month_'.$link->public_id" type="month" :label="__('scenarios.start_month')" :value="now()->format('Y-m')" required />
                                <x-input name="amount" :id="'al_amount_'.$link->public_id" inputmode="decimal" :label="__('planning.planned_amount').' ('.$workspace->currency.')'" required />
                                <x-select name="scope" :id="'al_scope_'.$link->public_id" :label="__('planning.apply_to')" value="recurring" :options="['recurring' => __('planning.scope_recurring'), 'month' => __('planning.scope_month'), 'forward' => __('planning.scope_forward'), 'year' => __('planning.scope_year')]" />
                                <x-button>{{ __('common.save') }}</x-button>
                            </form>
                        @endif
                    </x-card>
                @empty
                    <x-empty-state icon="wallet" :title="__('allowance.empty_title')" :text="__('allowance.empty_text')" />
                @endforelse
            </div>

            @if ($canEdit)
                <x-card :title="__('allowance.add')" :subtitle="__('allowance.add_hint')">
                    <form method="POST" action="{{ route('workspace.allowances.store', $workspace) }}" class="space-y-3">
                        @csrf
                        <x-select name="member" id="al_member" :label="__('ledger.member')" :options="$members" />
                        <x-select name="category" id="al_category" :label="__('ledger.category')" :options="$categories->mapWithKeys(fn ($c) => [$c->public_id => $c->name])->all()" :value="$categories->firstWhere('icon', 'wallet')?->public_id" />
                        <x-button class="w-full" icon="plus">{{ __('allowance.propose') }}</x-button>
                    </form>
                </x-card>
            @endif
        </div>
    @endif
</x-layouts.app>
