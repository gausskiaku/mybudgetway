<x-layouts.guest :title="__('auth.two_factor_title')">
    <div x-data="{ recovery: false }">
        <h1 class="text-[2rem] leading-tight font-semibold tracking-tight text-ink">{{ __('auth.two_factor_title') }}</h1>
        <p class="mt-1 text-sm text-muted" x-show="!recovery">{{ __('auth.two_factor_code_help') }}</p>
        <p class="mt-1 text-sm text-muted" x-show="recovery" x-cloak>{{ __('auth.two_factor_recovery_help') }}</p>
        <form method="POST" action="{{ route('two-factor.login') }}" class="mt-6 space-y-4">
            @csrf
            <div x-show="!recovery">
                <x-site.input name="code" :label="__('auth.two_factor_code')" inputmode="numeric" autocomplete="one-time-code" autofocus />
            </div>
            <div x-show="recovery" x-cloak>
                <x-site.input name="recovery_code" :label="__('auth.two_factor_recovery_code')" autocomplete="off" />
            </div>
            <x-site.button class="w-full" size="lg">{{ __('auth.login_action') }}</x-site.button>
        </form>
        <button type="button" class="mt-4 text-sm text-mint hover:underline" x-on:click="recovery = !recovery">
            <span x-show="!recovery">{{ __('auth.two_factor_use_recovery') }}</span>
            <span x-show="recovery" x-cloak>{{ __('auth.two_factor_use_code') }}</span>
        </button>
    </div>
</x-layouts.guest>
