@extends('admin.layout')
@section('content')
    <h1 class="mb-4 text-2xl font-semibold">{{ __('admin.nav.dashboard') }}</h1>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($stats as $key => $value)
            <x-card>
                <p class="text-xs text-muted">{{ __('admin.stats.'.$key) }}</p>
                <p class="tabular mt-1 text-2xl font-semibold">{{ $value }}</p>
            </x-card>
        @endforeach
    </div>
    <h2 class="mb-3 mt-8 text-lg font-semibold">{{ __('admin.health_title') }}</h2>
    <x-card padding="p-0">
        <dl class="divide-y divide-line text-sm">
            @foreach ($health as $key => $value)
                <div class="flex justify-between px-4 py-2.5">
                    <dt class="text-muted">{{ __('admin.health.'.$key) }}</dt>
                    <dd class="tabular font-medium">
                        @if (is_bool($value)) {{ $value ? __('admin.ok') : __('admin.error') }} @else {{ $value }} @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </x-card>
@endsection
