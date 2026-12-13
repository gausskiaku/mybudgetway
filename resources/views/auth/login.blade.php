<x-layouts.guest :title="__('auth.login_title')">
    <h1 class="text-[2rem] leading-tight font-semibold tracking-tight text-ink">{{ __('auth.login_title') }}</h1>
    <p class="mt-1 text-sm text-muted">{{ __('auth.login_subtitle') }}</p>

    @if (session('status'))
        <p class="mt-4 rounded-lg bg-accent/15 px-3 py-2 text-sm text-accent" role="status">{{ session('status') }}</p>
    @endif
    @if (session('invitation_token'))
        <p class="mt-4 rounded-lg bg-elevated px-3 py-2 text-sm" role="status">{{ __('workspaces.invitations.login_to_accept') }}</p>
    @endif

    @include('auth.partials.google-button')

    <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-4">
        @csrf
        <x-site.input name="email" type="email" :label="__('auth.email')" autocomplete="email" :value="invitation_email()" required autofocus />
        <x-site.input name="password" type="password" :label="__('auth.password_field')" autocomplete="current-password" required />
        <div class="flex items-center justify-between">
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="remember" class="size-4 rounded border-line bg-surface accent-[var(--c-accent)]"> {{ __('auth.remember') }}
            </label>
            <a href="{{ route('password.request') }}" class="text-sm text-mint hover:underline">{{ __('auth.forgot_link') }}</a>
        </div>
        <x-site.button class="w-full" size="lg">{{ __('auth.login_action') }}</x-site.button>
    </form>

    @if (settings('access.registration') === 'open')
    <p class="mt-6 text-center text-sm text-muted">
        {{ __('auth.no_account') }} <a href="{{ route('register') }}" class="font-medium text-mint hover:underline">{{ __('auth.register_link') }}</a>
    </p>
    @endif
</x-layouts.guest>
