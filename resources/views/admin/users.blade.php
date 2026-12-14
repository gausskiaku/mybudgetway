@extends('admin.layout')
@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.nav.users') }}</h1>
        <form method="GET" class="flex w-full gap-2 sm:w-auto" role="search">
            <label for="q" class="sr-only">{{ __('common.search') }}</label>
            <input id="q" name="q" value="{{ $search }}" type="search" class="h-11 min-w-0 flex-1 rounded-lg border border-line bg-surface px-3 text-sm sm:w-64" placeholder="{{ __('admin.search_users') }}">
            <x-button variant="secondary" icon="search">{{ __('common.search') }}</x-button>
        </form>
    </div>

    <nav class="no-scrollbar mb-4 flex gap-2 overflow-x-auto" aria-label="{{ __('admin.status') }}">
        @foreach (['' => __('common.all'), 'unverified' => __('admin.unverified'), 'suspended' => __('admin.suspended'), 'admin' => __('admin.platform_admin'), 'deleting' => __('admin.pending_deletion')] as $key => $label)
            <a href="{{ route('admin.users', array_filter(['q' => $search, 'status' => $key])) }}" @if ($status === $key) aria-current="true" @endif class="inline-flex min-h-11 shrink-0 items-center rounded-full border px-4 text-sm {{ $status === $key ? 'border-accent bg-accent/10' : 'border-line text-muted' }}">{{ $label }}</a>
        @endforeach
    </nav>
    <ul class="space-y-2" data-testid="admin-users">
        @forelse ($users as $u)
            <li>
                <a href="{{ route('admin.users.show', $u) }}" class="flex min-h-16 items-center gap-3 rounded-xl border border-line/60 bg-card px-4 py-3 hover:bg-elevated">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-elevated text-sm font-semibold">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center gap-2 font-medium">
                            <span class="truncate">{{ $u->name }}</span>
                            @if ($u->isPlatformAdmin())<span class="rounded-full bg-warning/15 px-2 py-0.5 text-xs text-warning">{{ __('admin.platform_admin') }}</span>@endif
                            @if ($u->isSuspended())<span class="rounded-full bg-danger/15 px-2 py-0.5 text-xs text-danger">{{ __('admin.suspended') }}</span>@endif
                            @if ($u->isPendingDeletion())<span class="rounded-full bg-danger/15 px-2 py-0.5 text-xs text-danger">{{ __('admin.pending_deletion') }}</span>@endif
                            @if (! $u->email_verified_at)<span class="rounded-full bg-elevated px-2 py-0.5 text-xs text-muted">{{ __('admin.unverified') }}</span>@endif
                        </span>
                        <span class="block truncate text-sm text-muted">{{ $u->email }}</span>
                    </span>
                    <span class="hidden text-right text-xs text-muted sm:block">
                        {{ trans_choice('admin.spaces_count', $u->workspaces_count, ['count' => $u->workspaces_count]) }}<br>
                        {{ __('admin.created') }} {{ \App\Modules\Shared\Support\Format::date($u->created_at->toImmutable()) }}
                    </span>
                    <x-icon name="chevron-right" class="size-4 text-muted" />
                </a>
            </li>
        @empty
            <li class="rounded-xl border border-line/60 bg-card px-4 py-6 text-center text-sm text-muted">{{ __('admin.no_users') }}</li>
        @endforelse
    </ul>
    <div class="mt-4">{{ $users->links() }}</div>
@endsection
