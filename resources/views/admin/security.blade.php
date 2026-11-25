@extends('admin.layout')
@section('content')
    <h1 class="mb-4 text-2xl font-semibold">{{ __('admin.nav.security') }}</h1>
    <ul class="space-y-2">
        @forelse ($events as $e)
            <li class="rounded-[16px] border border-line/60 bg-card px-4 py-3 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-medium">{{ __('admin.events.'.$e->type) }}</span>
                    <span class="tabular text-xs text-muted">{{ $e->created_at->format('Y-m-d H:i') }}</span>
                </div>
                <p class="mt-1 truncate text-xs text-muted">{{ $e->user?->email ?? '—' }} · <span class="font-mono">{{ $e->ip_hash ? substr($e->ip_hash, 0, 12).'…' : '—' }}</span></p>
            </li>
        @empty
            <li class="rounded-[16px] border border-line/60 bg-card px-4 py-6 text-center text-sm text-muted">{{ __('admin.no_events') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $events->links() }}</div>
@endsection
