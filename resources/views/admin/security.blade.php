@extends('admin.layout')
@section('content')
    <h1 class="mb-4 text-2xl font-semibold">{{ __('admin.nav.security') }}</h1>
    <x-card padding="p-0">
        <table class="w-full text-sm">
            <thead class="text-left text-xs text-muted">
                <tr><th class="px-4 py-2">{{ __('admin.when') }}</th><th class="px-4 py-2">{{ __('admin.event') }}</th><th class="px-4 py-2">{{ __('auth.email') }}</th><th class="px-4 py-2">{{ __('admin.ip_hash') }}</th></tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($events as $e)
                    <tr>
                        <td class="tabular px-4 py-2 whitespace-nowrap">{{ $e->created_at->format('Y-m-d H:i') }}</td>
                        <td class="px-4 py-2">{{ __('admin.events.'.$e->type) }}</td>
                        <td class="px-4 py-2">{{ $e->user?->email ?? '—' }}</td>
                        <td class="px-4 py-2 font-mono text-xs text-muted">{{ $e->ip_hash ? substr($e->ip_hash, 0, 12).'…' : '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-muted">{{ __('admin.no_events') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </x-card>
    <div class="mt-4">{{ $events->links() }}</div>
@endsection
