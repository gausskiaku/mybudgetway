<x-layouts.guest :title="__('auth.confirm_title')">
    <h1 class="text-[2rem] leading-tight font-semibold tracking-tight text-ink">{{ __('auth.confirm_title') }}</h1>
    <p class="mt-1 text-sm text-muted">{{ __('auth.confirm_subtitle') }}</p>
    <form method="POST" action="{{ route('password.confirm') }}" class="mt-6 space-y-4">
        @csrf
        <x-site.input name="password" type="password" :label="__('auth.password_field')" autocomplete="current-password" required autofocus />
        <x-site.button class="w-full" size="lg">{{ __('common.confirm') }}</x-site.button>
    </form>
</x-layouts.guest>
