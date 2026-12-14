@extends('admin.layout')
@section('content')
    <h1 class="mb-4 text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.nav.security') }}</h1>
    <form method="GET" class="mb-4 flex items-end gap-2">
        <x-select name="type" class="min-w-0 flex-1" :label="__('admin.event_type')" :value="$type" :placeholder="__('common.all')" :options="collect($types)->mapWithKeys(fn ($t) => [$t => __('admin.events.'.$t)])->all()" />
        <x-button variant="secondary">{{ __('common.filter') }}</x-button>
    </form>
    <ul class="space-y-2">
        @forelse ($events as $e)
            <li class="rounded-xl border border-line/60 bg-card px-4 py-3 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-medium">{{ __('admin.events.'.$e->type) }}</span>
                    <span class="tabular text-xs text-muted">{{ $e->created_at->format('Y-m-d H:i') }}</span>
                </div>
                <p class="mt-1 truncate text-xs text-muted">{{ $e->user?->email ?? '—' }} · <span class="font-mono">{{ $e->ip_hash ? substr($e->ip_hash, 0, 12).'…' : '—' }}</span></p>
            </li>
        @empty
            <li class="rounded-xl border border-line/60 bg-card px-4 py-6 text-center text-sm text-muted">{{ __('admin.no_events') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $events->links() }}</div>
@endsection
