<x-layouts.guest :title="__('dev.title')">
    <div class="-mx-5 space-y-8 sm:-mx-40">
        <h1 class="text-2xl font-semibold">{{ __('dev.title') }}</h1>

        <x-card :title="__('dev.buttons')">
            <div class="flex flex-wrap gap-2">
                <x-button type="button">{{ __('dev.primary') }}</x-button>
                <x-button type="button" variant="secondary">{{ __('dev.secondary') }}</x-button>
                <x-button type="button" variant="ghost">{{ __('dev.ghost') }}</x-button>
                <x-button type="button" variant="danger" icon="trash">{{ __('dev.danger') }}</x-button>
                <x-button type="button" size="sm" icon="plus">{{ __('dev.small') }}</x-button>
            </div>
        </x-card>

        <x-card :title="__('dev.inputs')">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input name="demo_name" :label="__('auth.name')" :hint="__('dev.hint')" />
                <x-input name="demo_error" :label="__('auth.email')" />
                <div x-data="amountField('12+8+30')" class="space-y-1.5">
                    <label for="demo_amount" class="block text-sm font-medium">{{ __('finance.amount') }}</label>
                    <input id="demo_amount" x-model="raw" inputmode="decimal" class="tabular block h-11 w-full rounded-[12px] border border-line bg-surface px-3">
                    <p class="text-xs text-muted" x-show="preview">= <span x-text="preview"></span></p>
                </div>
                <x-select name="demo_select" :label="__('workspaces.fields.type')" :options="['a' => __('workspaces.types.personal'), 'b' => __('workspaces.types.household')]" />
            </div>
        </x-card>

        <x-card :title="__('dev.amounts')">
            <div class="flex flex-wrap items-center gap-6">
                <x-amount value="1250.40" />
                <x-amount value="-500" />
                <x-amount value="0" />
                <x-amount value="3850" kind="income" />
                <x-amount value="129.99" kind="expense" />
                <x-amount value="-1500" size="xl" />
            </div>
        </x-card>

        <x-card :title="__('dev.status')">
            <div class="space-y-4">
                @foreach ([['normal', 45], ['warning', 85], ['exceeded', 104], ['unplanned', 100]] as [$s, $p])
                    <div class="flex items-center gap-3">
                        <x-status-badge :status="$s" class="w-28" />
                        <x-progress :pct="$p" :status="$s" :label="__('finance.status.'.$s)" class="flex-1" />
                        <span class="tabular w-12 text-right text-sm">{{ $p }} %</span>
                    </div>
                @endforeach
            </div>
        </x-card>

        <x-card :title="__('dev.month_switcher')">
            <x-month-switcher :month="now()->toImmutable()->startOfMonth()" route="dev.components" />
        </x-card>

        <x-card :title="__('dev.sheet_toast')">
            <div class="flex flex-wrap gap-2" x-data>
                <x-button type="button" variant="secondary" x-on:click="$dispatch('open-sheet', 'demo')">{{ __('dev.open_sheet') }}</x-button>
            </div>
            <div class="mt-4">
                <x-toast :message="__('dev.toast_message')" undo-url="#" />
            </div>
        </x-card>

        <x-empty-state icon="target" :title="__('dev.empty_title')" :text="__('dev.empty_text')">
            <x-button type="button" icon="plus">{{ __('dev.empty_action') }}</x-button>
        </x-empty-state>

        <x-bottom-sheet name="demo" :title="__('dev.sheet_title')">
            <p class="text-sm text-muted">{{ __('dev.sheet_text') }}</p>
        </x-bottom-sheet>
    </div>
</x-layouts.guest>
