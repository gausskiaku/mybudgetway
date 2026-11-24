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
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-3 lg:col-span-2">
                @forelse ($links as $link)
                    <x-card>
                        <div class="flex flex-wrap items-center gap-3">
                            <x-category-dot :category="$link->category" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-semibold">{{ $link->member->name }}</p>
                                <p class="text-xs text-muted">{{ $link->category->name }} · {{ __('allowance.mirrored') }}</p>
                            </div>
                            @if ($canEdit)
                                <form method="POST" action="{{ route('workspace.allowances.destroy', [$workspace, $link->public_id]) }}">@csrf @method('DELETE')
                                    <x-button variant="ghost" size="sm">{{ __('allowance.unlink') }}</x-button>
                                </form>
                            @endif
                        </div>
                        @if ($canEdit)
                            <form method="POST" action="{{ route('workspace.allowances.plan', [$workspace, $link->public_id]) }}" class="mt-4 grid gap-3 sm:grid-cols-4 sm:items-end">
                                @csrf @method('PUT')
                                <x-input name="month" :id="'al_month_'.$link->public_id" type="month" :label="__('scenarios.start_month')" :value="now()->format('Y-m')" required />
                                <x-input name="amount" :id="'al_amount_'.$link->public_id" inputmode="decimal" :label="__('planning.planned_amount')" required />
                                <x-select name="scope" :id="'al_scope_'.$link->public_id" :label="__('planning.apply_to')" value="forward" :options="['month' => __('planning.scope_month'), 'forward' => __('planning.scope_forward'), 'year' => __('planning.scope_year')]" />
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
                        <x-button class="w-full" icon="plus">{{ __('allowance.add') }}</x-button>
                    </form>
                </x-card>
            @endif
        </div>
    @endif
</x-layouts.app>
