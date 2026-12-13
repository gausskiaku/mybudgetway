<x-layouts.guest :title="__('auth.reset_title')">
    <h1 class="text-[2rem] leading-tight font-semibold tracking-tight text-ink">{{ __('auth.reset_title') }}</h1>

    <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-input name="email" type="email" :label="__('auth.email')" :value="$request->email" autocomplete="email" required />
        <x-input name="password" type="password" :label="__('auth.new_password')" autocomplete="new-password" required autofocus :hint="__('auth.password_hint', ['min' => settings('access.password_min')])" />
        <x-input name="password_confirmation" type="password" :label="__('auth.password_confirmation')" autocomplete="new-password" required />
        <x-button class="w-full" size="lg">{{ __('auth.reset_action') }}</x-button>
    </form>
</x-layouts.guest>
