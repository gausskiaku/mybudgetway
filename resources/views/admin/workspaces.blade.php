@extends('admin.layout')
@section('content')
    <h1 class="mb-1 text-2xl font-semibold">{{ __('admin.nav.workspaces') }}</h1>
    <p class="mb-4 text-sm text-muted">{{ __('admin.workspaces_notice') }}</p>
    <ul class="space-y-2">
        @foreach ($workspaces as $w)
            <li class="flex items-center justify-between gap-3 rounded-[16px] border border-line/60 bg-card px-4 py-3 text-sm">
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
