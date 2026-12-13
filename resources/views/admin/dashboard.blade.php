@extends('admin.layout')
@section('content')
    <h1 class="mb-4 text-2xl font-semibold">{{ __('admin.nav.dashboard') }}</h1>
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-testid="admin-stats">
        @foreach ($stats as $key => $value)
            <x-card>
                <p class="text-xs text-muted">{{ __('admin.stats.'.$key) }}</p>
                <p class="tabular mt-1 text-2xl font-semibold">{{ $value }}</p>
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
        <a href="{{ route('admin.settings') }}" class="flex min-h-14 items-center gap-3 rounded-[16px] border border-line bg-card px-4 py-3 hover:bg-elevated"><x-icon name="settings" class="text-mint" /> {{ __('admin.nav.settings') }}</a>
        <a href="{{ route('admin.system') }}" class="flex min-h-14 items-center gap-3 rounded-[16px] border border-line bg-card px-4 py-3 hover:bg-elevated"><x-icon name="tool" class="text-mint" /> {{ __('admin.nav.system') }}</a>
    </div>
@endsection
