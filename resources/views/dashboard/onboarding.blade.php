<x-layouts.app :title="__('dashboard.onboarding.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('dashboard.onboarding.title') }}</h1>
            <p class="text-sm text-muted">{{ __('dashboard.onboarding.subtitle') }}</p>
        </div>
    </x-slot:header>

    <form method="POST" action="{{ route('workspace.onboarding.store', $workspace) }}" class="mx-auto max-w-2xl space-y-6" x-data="{ currency: @js(old('currency', $workspace->currency)) }" data-testid="onboarding-form">
        @csrf
        @if (auth()->user()->can('update', $workspace) && ! $workspace->hasFinancialData())
            <x-card>
                <h2 class="text-lg font-semibold">{{ __('dashboard.onboarding.currency_q') }}</h2>
                <x-select name="currency" :label="__('workspaces.fields.currency')" :options="\App\Modules\Workspaces\Models\Workspace::currencyOptions()" :value="old('currency', $workspace->currency)" :hint="__('workspaces.currency_hint')" class="mt-3 max-w-sm" x-model="currency" />
            </x-card>
        @endif
        <x-card>
            <p class="text-xs font-semibold uppercase tracking-wide text-mint">{{ __('dashboard.onboarding.step', ['n' => 1]) }}</p>
            <h2 class="mt-1 text-lg font-semibold">{{ __('dashboard.onboarding.q1') }}</h2>
            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-input name="income_name" :label="__('workspaces.fields.name')" :placeholder="__('planning.income_name_placeholder')" maxlength="60" />
                <div class="space-y-1.5">
                    <label for="ob_income_amount" class="block text-sm font-medium text-fg">{{ __('planning.amount_per_payment') }} (<span x-text="currency" data-testid="ob-currency-income_amount">{{ old('currency', $workspace->currency) }}</span>)</label>
                    <input id="ob_income_amount" name="income_amount" value="{{ old('income_amount') }}" inputmode="decimal" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3 text-fg focus:outline-none focus:ring-2 focus:ring-accent">
                    @error('income_amount')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                </div>
                <x-select name="income_frequency" :label="__('planning.frequency')" value="monthly"
                    :options="collect(['weekly', 'biweekly', 'twice_monthly', 'monthly'])->mapWithKeys(fn ($f) => [$f => __('planning.frequencies.'.$f)])->all()" />
                <x-input name="income_date" type="date" :label="__('planning.first_payment_date')" :value="now()->toDateString()" />
            </div>
            <p class="mt-2 text-xs text-muted">{{ __('dashboard.onboarding.q1_hint') }}</p>
        </x-card>

        <x-card data-testid="onboarding-savings">
            <h2 class="text-lg font-semibold">{{ __('planner.onboarding_savings_q') }}</h2>
            <p class="text-sm text-muted">{{ __('planner.onboarding_savings_hint') }}</p>
            <div class="space-y-1.5 mt-3 max-w-xs">
                    <label for="ob_savings_amount" class="block text-sm font-medium text-fg">{{ __('planning.planned_amount') }} (<span x-text="currency" data-testid="ob-currency-savings_amount">{{ old('currency', $workspace->currency) }}</span>)</label>
                    <input id="ob_savings_amount" name="savings_amount" value="{{ old('savings_amount') }}" inputmode="decimal" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3 text-fg focus:outline-none focus:ring-2 focus:ring-accent">
                    @error('savings_amount')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                </div>
        </x-card>

        <x-card>
            <p class="text-xs font-semibold uppercase tracking-wide text-mint">{{ __('dashboard.onboarding.step', ['n' => 2]) }}</p>
            <h2 class="mt-1 text-lg font-semibold">{{ __('dashboard.onboarding.q2') }}</h2>
            <p class="text-sm text-muted">{{ __('dashboard.onboarding.q2_hint') }}</p>
            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach ($categories as $c)
                    <div class="flex min-w-0 items-center gap-2 rounded-[12px] border border-line bg-surface px-2 py-2 sm:gap-3 sm:px-3" data-testid="onboarding-category">
                        <x-category-dot :category="$c" size="size-8" />
                        <input name="names[{{ $c->public_id }}]" value="{{ old('names.'.$c->public_id, $c->name) }}" maxlength="60" aria-label="{{ __('dashboard.onboarding.rename', ['name' => $c->name]) }}"
                               class="h-9 min-w-0 flex-1 rounded-[10px] border border-transparent bg-transparent px-2 text-sm hover:border-line focus:border-line focus:bg-card focus:outline-none focus:ring-2 focus:ring-accent">
                        <span class="hidden shrink-0 text-xs text-muted sm:inline" x-text="currency">{{ old('currency', $workspace->currency) }}</span>
                        <input name="spend[{{ $c->public_id }}]" value="{{ old('spend.'.$c->public_id) }}" inputmode="decimal" placeholder="0" aria-label="{{ $c->name }}"
                               class="amount h-9 w-20 shrink-0 rounded-[10px] border border-line bg-card px-2 text-right">
                    </div>
                @endforeach
            </div>
            @error('spend.*')<p class="mt-2 text-sm text-danger" role="alert">{{ $message }}</p>@enderror
        </x-card>

        <x-card>
            <p class="text-xs font-semibold uppercase tracking-wide text-mint">{{ __('dashboard.onboarding.step', ['n' => 3]) }}</p>
            <h2 class="mt-1 text-lg font-semibold">{{ __('dashboard.onboarding.q3') }}</h2>
            @can('update', $workspace)
                <div class="space-y-1.5 mt-4 max-w-xs">
                    <label for="ob_opening_balance" class="block text-sm font-medium text-fg">{{ __('workspaces.fields.opening_balance') }} (<span x-text="currency" data-testid="ob-currency-opening_balance">{{ old('currency', $workspace->currency) }}</span>)</label>
                    <input id="ob_opening_balance" name="opening_balance" value="{{ old('opening_balance') }}" inputmode="decimal" class="block h-11 w-full rounded-[12px] border border-line bg-surface px-3 text-fg focus:outline-none focus:ring-2 focus:ring-accent">
                    @error('opening_balance')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                </div>
                <p class="text-xs text-muted">{{ __('dashboard.onboarding.q3_hint') }}</p>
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
