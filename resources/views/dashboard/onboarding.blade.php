<x-layouts.app :title="__('dashboard.onboarding.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('dashboard.onboarding.title') }}</h1>
            <p class="text-sm text-muted">{{ __('dashboard.onboarding.subtitle') }}</p>
        </div>
    </x-slot:header>

    <form method="POST" action="{{ route('workspace.onboarding.store', $workspace) }}" class="mx-auto max-w-2xl space-y-6">
        @csrf
        @if (auth()->user()->can('update', $workspace) && ! $workspace->hasFinancialData())
            <x-card>
                <h2 class="text-lg font-semibold">{{ __('dashboard.onboarding.currency_q') }}</h2>
                <x-select name="currency" :label="__('workspaces.fields.currency')" :options="\App\Modules\Workspaces\Models\Workspace::currencyOptions()" :value="old('currency', $workspace->currency)" :hint="__('workspaces.currency_hint')" class="mt-3 max-w-sm" />
            </x-card>
        @endif
        <x-card>
            <p class="text-xs font-semibold uppercase tracking-wide text-mint">{{ __('dashboard.onboarding.step', ['n' => 1]) }}</p>
            <h2 class="mt-1 text-lg font-semibold">{{ __('dashboard.onboarding.q1') }}</h2>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <x-input name="income_name" :label="__('workspaces.fields.name')" :placeholder="__('planning.income_name_placeholder')" maxlength="60" />
                <x-input name="income_amount" inputmode="decimal" :label="__('planning.amount_per_payment')" />
                <x-select name="income_frequency" :label="__('planning.frequency')" value="monthly"
                    :options="collect(['weekly', 'biweekly', 'twice_monthly', 'monthly'])->mapWithKeys(fn ($f) => [$f => __('planning.frequencies.'.$f)])->all()" />
                <x-input name="income_date" type="date" :label="__('planning.first_payment_date')" :value="now()->toDateString()" />
            </div>
            <p class="mt-2 text-xs text-muted">{{ __('dashboard.onboarding.q1_hint') }}</p>
        </x-card>

        <x-card data-testid="onboarding-savings">
            <h2 class="text-lg font-semibold">{{ __('planner.onboarding_savings_q') }}</h2>
            <p class="text-sm text-muted">{{ __('planner.onboarding_savings_hint') }}</p>
            <x-input name="savings_amount" inputmode="decimal" :label="__('planning.planned_amount').' ('.$workspace->currency.')'" class="mt-3 max-w-xs" />
        </x-card>

        <x-card>
            <p class="text-xs font-semibold uppercase tracking-wide text-mint">{{ __('dashboard.onboarding.step', ['n' => 2]) }}</p>
            <h2 class="mt-1 text-lg font-semibold">{{ __('dashboard.onboarding.q2') }}</h2>
            <p class="text-sm text-muted">{{ __('dashboard.onboarding.q2_hint') }}</p>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach ($categories as $c)
                    <label class="flex items-center gap-3 rounded-[12px] border border-line bg-surface px-3 py-2">
                        <x-category-dot :category="$c" size="size-8" />
                        <span class="min-w-0 flex-1 truncate text-sm">{{ $c->name }}</span>
                        <input name="spend[{{ $c->public_id }}]" value="{{ old('spend.'.$c->public_id) }}" inputmode="decimal" placeholder="0" aria-label="{{ $c->name }}"
                               class="amount h-9 w-24 rounded-[10px] border border-line bg-card px-2 text-right">
                    </label>
                @endforeach
            </div>
            @error('spend.*')<p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
        </x-card>

        <x-card>
            <p class="text-xs font-semibold uppercase tracking-wide text-mint">{{ __('dashboard.onboarding.step', ['n' => 3]) }}</p>
            <h2 class="mt-1 text-lg font-semibold">{{ __('dashboard.onboarding.q3') }}</h2>
            @can('update', $workspace)
                <x-input name="opening_balance" inputmode="decimal" :label="__('workspaces.fields.opening_balance')" :hint="__('dashboard.onboarding.q3_hint')" class="mt-4 max-w-xs" />
            @else
                <p class="mt-2 text-sm text-muted">{{ __('workspaces.owner_only') }}</p>
            @endcan
        </x-card>

        <div class="flex justify-end gap-2">
            <x-button variant="ghost" :href="route('workspace.dashboard', $workspace)">{{ __('dashboard.onboarding.later') }}</x-button>
            <x-button size="lg">{{ __('dashboard.onboarding.finish') }}</x-button>
        </div>
    </form>
</x-layouts.app>
