<x-layouts.guest>
    <div class="text-center">
        <img src="/icons/icon.svg" alt="" class="mx-auto mb-6 size-16">
        <h1 class="text-3xl font-semibold sm:text-4xl">{{ __('welcome.headline') }}</h1>
        <p class="mt-3 text-muted">{{ __('welcome.subline') }}</p>
        <ul class="mx-auto mt-6 max-w-sm space-y-2 text-left text-sm">
            <li class="flex gap-2"><x-icon name="check" class="size-5 text-accent" /> {{ __('welcome.point1') }}</li>
            <li class="flex gap-2"><x-icon name="check" class="size-5 text-accent" /> {{ __('welcome.point2') }}</li>
            <li class="flex gap-2"><x-icon name="check" class="size-5 text-accent" /> {{ __('welcome.point3') }}</li>
        </ul>
        <div class="mt-8 flex flex-col gap-3">
            <x-button :href="route('register')" size="lg">{{ __('auth.register_action') }}</x-button>
            <x-button :href="route('login')" variant="secondary" size="lg">{{ __('auth.login_action') }}</x-button>
        </div>
    </div>
</x-layouts.guest>
