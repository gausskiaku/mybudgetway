@extends('admin.layout')
@section('content')
    <header class="mb-6">
        <p class="eyebrow">{{ __('admin.nav.dashboard') }}</p>
        <h1 class="mt-1 text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.dashboard.greeting', ['name' => \Illuminate\Support\Str::before(auth()->user()->name, ' ')]) }}</h1>
        <p class="mt-1 text-sm text-muted">{{ __('admin.dashboard.subtitle', ['brand' => brand_name()]) }}</p>
    </header>
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-testid="admin-stats">
        @foreach ($stats as $key => $value)
            <x-card>
                <p class="eyebrow">{{ __('admin.stats.'.$key) }}</p>
                <p class="tabular mt-2 font-display text-[1.9rem] font-semibold leading-none tracking-tight text-ink">{{ $value }}</p>
            </x-card>
        @endforeach
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-3">
        <x-card :title="__('admin.stats.signups')" :subtitle="__('admin.stats.signups_help')" class="lg:col-span-2">
            <div class="h-56"><canvas data-chart='@json($chart)' role="img" aria-label="{{ __('admin.stats.signups') }}"></canvas></div>
        </x-card>
        <x-card :title="__('admin.stats.by_type')">
            <dl class="divide-y divide-line text-sm">
                @foreach (['personal', 'household', 'trip', 'property', 'other'] as $type)
                        <div class="flex justify-between py-2.5">
                            <dt class="text-muted">{{ __('workspaces.types.'.$type) }}</dt>
                            <dd class="tabular font-medium">{{ $byType[$type] ?? 0 }}</dd>
                        </div>
                @endforeach
            </dl>
        </x-card>
    </div>

    <div class="mt-6 grid gap-3 sm:grid-cols-2">
        <a href="{{ route('admin.settings') }}" class="group flex min-h-14 items-center gap-3 rounded-xl border border-line bg-card px-4 py-3 font-medium shadow-paper hover:border-line-strong"><span class="grid size-9 place-items-center rounded-lg bg-accent/10 text-accent"><x-icon name="settings" class="size-5" /></span> {{ __('admin.nav.settings') }} <x-icon name="arrow-right" class="ml-auto size-4 text-muted transition-transform group-hover:translate-x-0.5" /></a>
        <a href="{{ route('admin.system') }}" class="group flex min-h-14 items-center gap-3 rounded-xl border border-line bg-card px-4 py-3 font-medium shadow-paper hover:border-line-strong"><span class="grid size-9 place-items-center rounded-lg bg-accent/10 text-accent"><x-icon name="tool" class="size-5" /></span> {{ __('admin.nav.system') }} <x-icon name="arrow-right" class="ml-auto size-4 text-muted transition-transform group-hover:translate-x-0.5" /></a>
    </div>
@endsection
