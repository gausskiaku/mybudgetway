@extends('admin.layout')
@section('content')
    <div class="mb-2 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.errors_page.title') }}</h1>
        <div class="flex gap-1 rounded-lg bg-elevated p-1 text-sm">
            <a href="{{ route('admin.errors') }}" class="inline-flex min-h-11 items-center rounded-md px-3 {{ $open ? 'bg-card' : 'text-muted' }}">{{ __('admin.errors_page.open_tab') }}</a>
            <a href="{{ route('admin.errors', ['show' => 'resolved']) }}" class="inline-flex min-h-11 items-center rounded-md px-3 {{ $open ? 'text-muted' : 'bg-card' }}">{{ __('admin.errors_page.resolved_tab') }}</a>
        </div>
    </div>
    <p class="mb-4 text-sm text-muted">{{ __('admin.errors_page.intro') }} <a href="{{ route('admin.settings.edit', 'alerts') }}" class="text-mint underline">{{ __('admin_settings.sections.alerts.title') }}</a></p>
    @unless ($mailConfigured)<p class="mb-4 rounded-lg bg-warning/15 px-3 py-2 text-sm text-warning">{{ __('contact.reasons.not_configured') }}</p>@endunless
    <ul class="space-y-3" data-testid="admin-errors">
        @forelse ($errorsList as $e)
            <li class="rounded-xl border border-line/60 bg-card p-4 text-sm">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $e->status >= 500 ? 'bg-exceeded text-on-exceeded' : 'bg-warning/15 text-warning' }}">{{ $e->status ?: __('admin.errors_page.browser') }}</span>
                    <span class="min-w-0 break-all font-medium">{{ $e->path }}</span>
                    <span class="ml-auto text-xs text-muted">{{ trans_choice('admin.errors_page.hits', $e->hits, ['count' => $e->hits]) }} · {{ $e->last_at->format('Y-m-d H:i') }}</span>
                </div>
                <p class="mt-2 break-words"><span class="text-muted">{{ $e->kind }}</span> {{ $e->message }}</p>
                @if ($e->place)<p class="mt-1 break-all font-mono text-xs text-muted">{{ $e->place }}</p>@endif
                <form method="POST" action="{{ route('admin.errors.resolve', $e->public_id) }}" class="mt-3">@csrf <x-button size="sm" variant="secondary" icon="check">{{ $e->resolved_at ? __('contact.reopen') : __('admin.errors_page.resolve') }}</x-button></form>
            </li>
        @empty
            <li class="rounded-xl border border-line/60 bg-card px-4 py-6 text-center text-sm text-muted">{{ __('admin.errors_page.empty') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $errorsList->links() }}</div>
@endsection
