{{-- One-time installer (shared hosting without SSH). Disabled after use. --}}
<x-layouts.guest :title="__('install.title')">
    <div class="space-y-4" data-testid="installer">
        <h1 class="text-2xl font-semibold">{{ __('install.title') }}</h1>
        @if (session('toast'))<p class="rounded-[12px] bg-accent/15 px-3 py-2 text-sm text-accent" role="status">{{ session('toast') }}</p>@endif

        <div class="rounded-[16px] border border-line bg-card p-5">
            <p class="text-sm font-semibold">1. {{ __('install.step_tables') }}</p>
            @if ($migrated)
                <p class="mt-2 text-sm text-accent">{{ __('install.tables_ok') }}</p>
            @endif
            <form method="POST" action="{{ route('install.migrate', $token) }}" class="mt-3">
                @csrf
                <x-button variant="secondary" class="w-full">{{ $migrated ? __('install.run_again') : __('install.create_tables') }}</x-button>
            </form>
        </div>

        @if ($migrated)
            <div class="rounded-[16px] border border-line bg-card p-5">
                <p class="text-sm font-semibold">2. {{ __('install.step_admin') }}</p>
                <p class="mt-1 text-xs text-muted">{{ __('install.admin_hint') }}</p>
                <form method="POST" action="{{ route('install.admin', $token) }}" class="mt-3 space-y-3">
                    @csrf
                    <x-input name="name" :label="__('auth.name')" required maxlength="80" />
                    <x-input name="email" type="email" :label="__('auth.email')" required />
                    <x-input name="password" type="password" :label="__('auth.password_field')" autocomplete="new-password" required />
                    <x-input name="password_confirmation" type="password" :label="__('auth.password_confirmation')" autocomplete="new-password" required />
                    <x-button class="w-full">{{ __('install.create_admin') }}</x-button>
                </form>
            </div>
        @endif
    </div>
</x-layouts.guest>
