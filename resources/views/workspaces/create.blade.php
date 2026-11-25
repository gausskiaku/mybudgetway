<x-layouts.app :title="__('workspaces.create_title')">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('workspaces.create_title') }}</h1>
            <p class="text-sm text-muted">{{ __('workspaces.create_subtitle') }}</p>
        </div>
    </x-slot:header>

    <x-card class="max-w-xl">
        <form method="POST" action="{{ route('workspaces.store') }}" class="space-y-4">
            @csrf
            <x-input name="name" :label="__('workspaces.fields.name')" required maxlength="80" autofocus :placeholder="__('workspaces.name_placeholder')" />
            <x-select name="type" :label="__('workspaces.fields.type')" :options="collect(\App\Modules\Workspaces\Models\Workspace::TYPES)->mapWithKeys(fn ($t) => [$t => __('workspaces.types.'.$t)])->all()" value="household" />
            @include('workspaces.partials.color-picker', ['value' => old('color', '#39B982')])
            <div class="grid gap-4 sm:grid-cols-2">
                <x-select name="currency" :label="__('workspaces.fields.currency')" :options="\App\Modules\Workspaces\Models\Workspace::currencyOptions()" :value="settings('locale.currency')" :hint="__('workspaces.currency_hint')" />
                <x-input name="start_month" type="month" :label="__('workspaces.fields.start_month')" :value="now()->format('Y-m')" required />
            </div>
            <x-input name="opening_balance" inputmode="decimal" :label="__('workspaces.fields.opening_balance')" value="0" :hint="__('workspaces.opening_balance_hint')" required />
            <div class="flex justify-end gap-2 pt-2">
                <x-button variant="ghost" :href="url()->previous()">{{ __('common.cancel') }}</x-button>
                <x-button>{{ __('workspaces.create_action') }}</x-button>
            </div>
        </form>
    </x-card>
</x-layouts.app>
