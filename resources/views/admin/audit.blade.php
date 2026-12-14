@extends('admin.layout')
@section('content')
    <h1 class="mb-1 text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.nav.audit') }}</h1>
    <p class="mb-4 text-sm text-muted">{{ __('admin_settings.audit_help') }}</p>
    <ul class="space-y-2" data-testid="audit-log">
        @forelse ($logs as $log)
            <li class="rounded-xl border border-line/60 bg-card px-4 py-3 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-medium">{{ \Illuminate\Support\Facades\Lang::has('admin_settings.audit_actions.'.str_replace('.', '_', $log->action)) ? __('admin_settings.audit_actions.'.str_replace('.', '_', $log->action)) : $log->action }}</span>
                    <span class="tabular text-xs text-muted">{{ \App\Modules\Shared\Support\Format::date($log->created_at->toImmutable()) }} {{ $log->created_at->format('H:i') }}</span>
                </div>
                <p class="mt-1 text-xs text-muted">
                    {{ $log->user?->email ?? '—' }}
                    @if (! empty($log->changed_fields)) · <span class="font-mono">{{ implode(', ', (array) $log->changed_fields) }}</span>@endif
                </p>
            </li>
        @empty
            <li class="rounded-xl border border-line/60 bg-card px-4 py-6 text-center text-sm text-muted">{{ __('admin.no_events') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $logs->links() }}</div>
@endsection
