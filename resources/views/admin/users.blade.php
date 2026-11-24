@extends('admin.layout')
@section('content')
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">{{ __('admin.nav.users') }}</h1>
        <form method="GET" class="flex gap-2">
            <label for="q" class="sr-only">{{ __('common.search') }}</label>
            <input id="q" name="q" value="{{ $search }}" class="h-10 rounded-[12px] border border-line bg-surface px-3 text-sm" placeholder="{{ __('common.search') }}">
            <x-button size="sm" variant="secondary">{{ __('common.search') }}</x-button>
        </form>
    </div>
    <x-card padding="p-0">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-xs text-muted">
                    <tr><th class="px-4 py-2">{{ __('auth.name') }}</th><th class="px-4 py-2">{{ __('auth.email') }}</th><th class="px-4 py-2">{{ __('admin.verified') }}</th><th class="px-4 py-2">{{ __('admin.workspaces_count') }}</th><th class="px-4 py-2">{{ __('admin.status') }}</th><th class="px-4 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($users as $u)
                        <tr>
                            <td class="px-4 py-2">{{ $u->name }} @if ($u->isPlatformAdmin())<span class="text-xs text-warning">({{ __('admin.platform_admin') }})</span>@endif</td>
                            <td class="px-4 py-2">{{ $u->email }}</td>
                            <td class="px-4 py-2">{{ $u->email_verified_at ? __('common.yes') : __('common.no') }}</td>
                            <td class="tabular px-4 py-2">{{ $u->workspaces_count }}</td>
                            <td class="px-4 py-2">{{ $u->isSuspended() ? __('admin.suspended') : __('admin.active') }}</td>
                            <td class="px-4 py-2 text-right">
                                @if ($u->id !== auth()->id())
                                    @if ($u->isSuspended())
                                        <form method="POST" action="{{ route('admin.users.activate', $u) }}">@csrf <x-button size="sm" variant="secondary">{{ __('admin.activate') }}</x-button></form>
                                    @else
                                        <form method="POST" action="{{ route('admin.users.suspend', $u) }}">@csrf <x-button size="sm" variant="danger">{{ __('admin.suspend') }}</x-button></form>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-card>
    <div class="mt-4">{{ $users->links() }}</div>
@endsection
