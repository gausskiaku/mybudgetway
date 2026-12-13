<x-layouts.guest :title="__('auth.register_title')">
    <h1 class="text-[2rem] leading-tight font-semibold tracking-tight text-ink">{{ __('auth.register_title') }}</h1>
    <p class="mt-1 text-sm text-muted">{{ __('auth.register_subtitle') }}</p>

    @include('auth.partials.google-button')

    <form method="POST" action="{{ route('register') }}" class="mt-6 space-y-4">
        @csrf
        {{-- Bot protection: hidden honeypot + signed start time --}}
        <div class="hidden" aria-hidden="true" data-testid="honeypot">
            <label for="website">{{ __('auth.honeypot_label') }}</label>
            <input type="text" id="website" aria-hidden="true" name="{{ \App\Modules\Identity\Support\RegistrationGuard::HONEYPOT }}" tabindex="-1" autocomplete="off">
        </div>
        <input type="hidden" name="{{ \App\Modules\Identity\Support\RegistrationGuard::TIMESTAMP }}" value="{{ \App\Modules\Identity\Support\RegistrationGuard::token() }}">

        <x-site.input name="name" :label="__('auth.name')" autocomplete="name" required autofocus maxlength="80" />
        <x-site.input name="email" type="email" :label="__('auth.email')" autocomplete="email" :value="invitation_email()" required />
        <x-site.input name="password" type="password" :label="__('auth.password_field')" autocomplete="new-password" required :hint="__('auth.password_hint', ['min' => settings('access.password_min')])" />
        <x-site.input name="password_confirmation" type="password" :label="__('auth.password_confirmation')" autocomplete="new-password" required />
        <x-site.button class="w-full" size="lg">{{ __('auth.register_action') }}</x-site.button>
    </form>

    <p class="mt-4 text-center text-xs text-muted">{{ __('auth.privacy_note') }}</p>
    <p class="mt-6 text-center text-sm text-muted">
        {{ __('auth.have_account') }} <a href="{{ route('login') }}" class="font-medium text-mint hover:underline">{{ __('auth.login_link') }}</a>
    </p>
</x-layouts.guest>
