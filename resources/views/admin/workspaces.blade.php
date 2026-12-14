@extends('admin.layout')
@section('content')
    <h1 class="mb-1 text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.nav.workspaces') }}</h1>
    <p class="mb-4 text-sm text-muted">{{ __('admin.workspaces_notice') }}</p>
    <form method="GET" class="mb-4 flex gap-2" role="search">
        <input name="q" value="{{ $search }}" type="search" aria-label="{{ __('common.search') }}" placeholder="{{ __('common.search') }}" class="h-11 min-w-0 flex-1 rounded-lg border border-line bg-surface px-3">
        <x-button variant="secondary" icon="search">{{ __('common.search') }}</x-button>
    </form>
    <ul class="space-y-2">
        @foreach ($workspaces as $w)
            <li class="flex items-center justify-between gap-3 rounded-xl border border-line/60 bg-card px-4 py-3 text-sm">
                <span class="min-w-0">
                    <span class="block truncate font-medium">{{ $w->name }}</span>
                    <span class="block text-xs text-muted">{{ __('workspaces.types.'.$w->type) }} · {{ __('admin.created') }} {{ \App\Modules\Shared\Support\Format::date($w->created_at->toImmutable()) }}</span>
                </span>
                <span class="tabular shrink-0 text-xs text-muted">{{ trans_choice('admin.members_n', $w->memberships_count, ['count' => $w->memberships_count]) }}</span>
            </li>
        @endforeach
    </ul>
    <div class="mt-4">{{ $workspaces->links() }}</div>
@endsection
