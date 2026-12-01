<x-layouts.app :title="__('workspaces.settings_title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('workspaces.settings_title') }}</h1>
            <p class="text-sm text-muted">{{ $workspace->name }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('manageMembers', $workspace)
                <x-button variant="ghost" :href="route('workspace.activity', $workspace)" icon="clock">{{ __('account.activity.title') }}</x-button>
            @endcan
            <x-button variant="secondary" :href="route('workspace.members', $workspace)" icon="users">{{ __('workspaces.members.title') }}</x-button>
        </div>
    </x-slot:header>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card :title="__('workspaces.general')" class="lg:col-span-2">
            @unless ($canEdit)
                <p class="mb-4 flex items-center gap-2 rounded-[12px] bg-elevated px-3 py-2 text-sm text-muted"><x-icon name="lock" class="size-4" /> {{ __('workspaces.owner_only') }}</p>
            @endunless
            <form method="POST" action="{{ route('workspace.settings.update', $workspace) }}" class="space-y-4">
                @csrf @method('PUT')
                <fieldset @disabled(! $canEdit) class="space-y-4">
                    <x-input name="name" :label="__('workspaces.fields.name')" :value="$workspace->name" required maxlength="80" />
                    <x-select name="type" :label="__('workspaces.fields.type')" :value="$workspace->type" :options="collect(\App\Modules\Workspaces\Models\Workspace::TYPES)->mapWithKeys(fn ($t) => [$t => __('workspaces.types.'.$t)])->all()" />
                    @include('workspaces.partials.color-picker', ['value' => old('color', $workspace->color), 'disabled' => ! $canEdit])
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-select name="currency" :label="__('workspaces.fields.currency')" :value="$workspace->currency" :options="\App\Modules\Workspaces\Models\Workspace::currencyOptions()" />
                        @if ($workspace->hasFinancialData())
                            <p class="mt-1 text-xs text-warning">{{ __('workspaces.currency_change_warning') }}</p>
                            <label class="mt-1 flex items-center gap-2 text-xs"><input type="checkbox" name="currency_confirm" value="1" class="size-4"> {{ __('workspaces.currency_confirm') }}</label>
                        @endif
                        <x-input name="start_month" type="month" :label="__('workspaces.fields.start_month')" :value="$workspace->start_month->format('Y-m')" required />
                    </div>
                    <x-input name="opening_balance" inputmode="decimal" :label="__('workspaces.fields.opening_balance')" :value="\App\Modules\Shared\Support\Format::input($workspace->opening_balance)" :hint="__('workspaces.opening_balance_hint')" required />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-input name="warn_pct" type="number" min="1" max="99" :label="__('workspaces.fields.warn_pct')" :value="$workspace->warn_pct" required />
                        <x-input name="exceed_pct" type="number" min="50" max="200" :label="__('workspaces.fields.exceed_pct')" :value="$workspace->exceed_pct" required />
                    </div>
                    <label class="flex items-start gap-3 rounded-[12px] bg-surface p-3">
                        <input type="checkbox" name="members_can_edit_plan" value="1" class="mt-0.5 size-4 accent-[var(--c-accent)]" @checked(old('members_can_edit_plan', $workspace->members_can_edit_plan))>
                        <span>
                            <span class="block text-sm font-medium">{{ __('workspaces.fields.members_can_edit_plan') }}</span>
                            <span class="block text-xs text-muted">{{ __('workspaces.members_can_edit_plan_hint') }}</span>
                        </span>
                    </label>
                    @if ($canEdit)
                        <div class="flex justify-end"><x-button>{{ __('common.save') }}</x-button></div>
                    @endif
                </fieldset>
            </form>
        </x-card>

        @if (\App\Modules\Shared\Support\Installed::manualRate() && ! \App\Modules\Platform\ExchangeRates::hasAutomatic($workspace->currency))
            @php $mr = $workspace->manual_rate_currency ? $workspace->manualRateFor($workspace->manual_rate_currency) : null; @endphp
            <x-card :title="__('workspaces.manual_rate.title')" class="lg:col-span-2" data-testid="manual-rate">
                @if ($mr)
                    <p class="text-sm" data-testid="manual-rate-current">1 {{ $workspace->manual_rate_currency }} = {{ \App\Modules\Shared\Support\Format::number($workspace->manual_rate) }} {{ $workspace->currency }} · {{ __('workspaces.manual_rate.on', ['date' => \App\Modules\Shared\Support\Format::date($mr['date'])]) }}</p>
                    @if ($mr['stale'])<p class="text-xs text-warning" data-testid="manual-rate-stale">{{ __('workspaces.manual_rate.stale') }}</p>@endif
                @else
                    <p class="text-sm text-muted">{{ __('workspaces.manual_rate.none', ['currency' => $workspace->currency]) }}</p>
                @endif
                @if ($canEdit)
                    <form method="POST" action="{{ route('workspace.settings.rate', $workspace) }}" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf @method('PUT')
                        <x-select name="manual_rate_currency" id="mr_currency" :label="__('workspaces.manual_rate.one')" :value="$workspace->manual_rate_currency ?? 'USD'" :options="collect(\App\Modules\Workspaces\Models\Workspace::CURRENCIES)->reject(fn ($c) => $c === $workspace->currency)->mapWithKeys(fn ($c) => [$c => '1 '.$c])->all()" />
                        <x-input name="manual_rate" id="mr_rate" inputmode="decimal" :label="__('workspaces.manual_rate.equals', ['currency' => $workspace->currency])" :value="$workspace->manual_rate !== null ? rtrim(rtrim((string) $workspace->manual_rate, '0'), '.') : null" placeholder="2850" required class="min-w-32 flex-1" />
                        <x-button variant="secondary">{{ __('common.save') }}</x-button>
                    </form>
                @endif
            </x-card>
        @endif

        <div class="space-y-6">
            @can('leave', $workspace)
                <x-card :title="__('workspaces.leave_title')">
                    <p class="text-sm text-muted">{{ __('workspaces.leave_text') }}</p>
                    <form method="POST" action="{{ route('workspace.leave', $workspace) }}" class="mt-4">
                        @csrf
                        <x-button variant="danger" class="w-full">{{ __('workspaces.leave_action') }}</x-button>
                    </form>
                </x-card>
            @endcan

            @can('delete', $workspace)
                <x-card :title="__('workspaces.delete_title')">
                    <p class="text-sm text-muted">{{ __('workspaces.delete_text') }}</p>
                    <form method="POST" data-confirm="{{ __('workspaces.delete_confirm_text') }}" action="{{ route('workspace.destroy', $workspace) }}" class="mt-4 space-y-3">
                        @csrf @method('DELETE')
                        <x-input name="confirm_name" :label="__('workspaces.delete_confirm_label', ['name' => $workspace->name])" autocomplete="off" />
                        <x-button variant="danger" class="w-full" icon="trash">{{ __('workspaces.delete_action') }}</x-button>
                    </form>
                </x-card>
            @endcan
        </div>
    </div>
</x-layouts.app>
