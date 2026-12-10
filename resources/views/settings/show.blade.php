<x-layouts.app :title="__('settings.title')">
    <x-slot:header>
        <h1 class="text-2xl font-semibold">{{ __('settings.title') }}</h1>
    </x-slot:header>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-card :title="__('settings.preferences')">
            <form method="POST" action="{{ route('settings.preferences') }}" class="space-y-4">
                @csrf @method('PUT')
                <x-select name="locale" :label="__('common.language')" :value="$user->locale" :options="['fr' => __('common.languages.fr'), 'en' => __('common.languages.en')]" />
                <x-select name="theme" :label="__('settings.theme')" :value="$user->theme" :options="['dark' => __('settings.themes.dark'), 'light' => __('settings.themes.light')]" />
                <x-select name="planning_view" :label="__('settings.planning_view')" :value="$user->planning_view" :options="['monthly' => __('settings.planning_views.monthly'), 'annual' => __('settings.planning_views.annual')]" :hint="__('settings.planning_view_hint')" />
                @if (\App\Modules\Insights\Services\MonthRecapMailer::installed() && feature_enabled('month_recap'))
                    <div id="monthly-recap">
                        <label class="flex items-start gap-3 text-sm">
                            <input type="hidden" name="monthly_recap" value="0">
                            <input type="checkbox" name="monthly_recap" value="1" class="mt-0.5 size-5 shrink-0" @checked($user->monthly_recap) data-testid="monthly-recap">
                            <span><span class="font-medium">{{ __('settings.monthly_recap') }}</span><span class="mt-0.5 block text-xs text-muted">{{ __('settings.monthly_recap_hint') }}</span></span>
                        </label>
                        <label class="mt-2 flex items-start gap-3 pl-8 text-sm">
                            <input type="hidden" name="monthly_recap_pdf" value="0">
                            <input type="checkbox" name="monthly_recap_pdf" value="1" class="mt-0.5 size-5 shrink-0" @checked($user->monthly_recap_pdf) data-testid="monthly-recap-pdf">
                            <span><span class="font-medium">{{ __('settings.monthly_recap_pdf') }}</span><span class="mt-0.5 block text-xs text-muted">{{ __('settings.monthly_recap_pdf_hint') }}</span></span>
                        </label>
                    </div>
                @else
                    <input type="hidden" name="monthly_recap" value="{{ $user->monthly_recap ? 1 : 0 }}">
                    <input type="hidden" name="monthly_recap_pdf" value="{{ $user->monthly_recap_pdf ? 1 : 0 }}">
                @endif
                <div class="flex justify-end"><x-button>{{ __('common.save') }}</x-button></div>
            </form>
        </x-card>

        <x-card :title="__('settings.profile')">
            <form method="POST" action="{{ route('user-profile-information.update') }}" class="space-y-4">
                @csrf @method('PUT')
                <x-input name="name" :label="__('auth.name')" :value="$user->name" bag="updateProfileInformation" required maxlength="80" />
                <x-input name="email" type="email" :label="__('auth.email')" :value="$user->email" bag="updateProfileInformation" required :hint="__('settings.email_change_hint')" />
                <div class="flex justify-end"><x-button>{{ __('common.save') }}</x-button></div>
            </form>
        </x-card>

        <x-card :title="__('settings.password')">
            <form method="POST" action="{{ route('user-password.update') }}" class="space-y-4">
                @csrf @method('PUT')
                <x-input name="current_password" type="password" :label="__('settings.current_password')" bag="updatePassword" autocomplete="current-password" required />
                <x-input name="password" type="password" :label="__('auth.new_password')" bag="updatePassword" autocomplete="new-password" required :hint="__('auth.password_hint', ['min' => settings('access.password_min')])" />
                <x-input name="password_confirmation" type="password" :label="__('auth.password_confirmation')" bag="updatePassword" autocomplete="new-password" required />
                <div class="flex justify-end"><x-button>{{ __('settings.update_password') }}</x-button></div>
            </form>
        </x-card>

        <x-card :title="__('settings.two_factor')" :subtitle="__('settings.two_factor_text')">
            @error('two_factor')<p class="mb-3 rounded-[12px] bg-warning/15 px-3 py-2 text-sm text-warning" role="alert">{{ $message }}</p>@enderror
            @if (! $user->two_factor_secret)
                <form method="POST" action="{{ route('two-factor.enable') }}">
                    @csrf
                    <x-button icon="lock">{{ __('settings.two_factor_enable') }}</x-button>
                </form>
            @elseif (! $user->two_factor_confirmed_at)
                <p class="text-sm">{{ __('settings.two_factor_scan') }}</p>
                <div class="my-4 inline-block rounded-[12px] bg-white p-3">{!! $user->twoFactorQrCodeSvg() !!}</div>
                <form method="POST" action="{{ route('two-factor.confirm') }}" class="space-y-3">
                    @csrf
                    <x-input name="code" :label="__('auth.two_factor_code')" inputmode="numeric" autocomplete="one-time-code" bag="confirmTwoFactorAuthentication" required />
                    <x-button>{{ __('common.confirm') }}</x-button>
                </form>
            @else
                <p class="flex items-center gap-2 text-sm text-accent"><x-icon name="check" class="size-4" /> {{ __('settings.two_factor_on') }}</p>
                @if (session('status') === 'two-factor-authentication-confirmed' || session('status') === 'recovery-codes-generated')
                    <p class="mt-3 text-sm">{{ __('settings.recovery_codes_text') }}</p>
                    <ul class="mt-2 grid grid-cols-2 gap-1 rounded-[12px] bg-surface p-3 font-mono text-sm">
                        @foreach ($user->recoveryCodes() as $code)<li>{{ $code }}</li>@endforeach
                    </ul>
                @endif
                <div class="mt-4 flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('two-factor.recovery-codes') }}">@csrf <x-button variant="secondary" size="sm">{{ __('settings.recovery_codes_regenerate') }}</x-button></form>
                    <form method="POST" data-confirm="{{ __('settings.two_factor_disable_confirm') }}" data-confirm-action="{{ __('settings.two_factor_disable') }}" data-confirm-title="{{ __('settings.two_factor_disable') }}" action="{{ route('two-factor.disable') }}">@csrf @method('DELETE') <x-button variant="danger" size="sm">{{ __('settings.two_factor_disable') }}</x-button></form>
                </div>
            @endif
        </x-card>

        @includeIf('settings.partials.account')
    </div>
</x-layouts.app>
