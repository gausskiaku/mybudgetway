<x-layouts.guest :title="__('auth.forgot_title')">
    <h1 class="text-[2rem] leading-tight font-semibold tracking-tight text-ink">{{ __('auth.forgot_title') }}</h1>
    <p class="mt-1 text-sm text-muted">{{ __('auth.forgot_subtitle') }}</p>

    @if (session('status'))
        <p class="mt-4 rounded-lg bg-accent/15 px-3 py-2 text-sm text-accent" role="status">{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
        @csrf
        <x-site.input name="email" type="email" :label="__('auth.email')" autocomplete="email" required autofocus />
        <x-site.button class="w-full" size="lg">{{ __('auth.forgot_action') }}</x-site.button>
    </form>
    <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="text-mint hover:underline">{{ __('auth.back_to_login') }}</a></p>
</x-layouts.guest>
