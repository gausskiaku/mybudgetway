{{-- Registration closed or invitation-only (set by the platform admin). --}}
<x-layouts.guest :title="__('admin_settings.registration_closed_title')">
    <div class="rounded-xl border border-line bg-card p-6 text-center" data-testid="registration-closed">
        <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-elevated text-muted"><x-icon name="lock" /></span>
        <h1 class="mt-4 text-xl font-semibold">{{ __('admin_settings.registration_closed_title') }}</h1>
        <p class="mt-2 text-muted">{{ __($mode === 'invite' ? 'admin_settings.registration_invite_text' : 'admin_settings.registration_closed_text') }}</p>
        <x-site.button :href="route('login')" class="mt-6 w-full">{{ __('auth.login_link') }}</x-site.button>
    </div>
</x-layouts.guest>
