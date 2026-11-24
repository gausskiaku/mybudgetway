@extends('admin.layout')
@section('content')
    <h1 class="mb-1 text-2xl font-semibold">{{ __('admin.nav.workspaces') }}</h1>
    <p class="mb-4 text-sm text-muted">{{ __('admin.workspaces_notice') }}</p>
    <x-card padding="p-0">
        <table class="w-full text-sm">
            <thead class="text-left text-xs text-muted">
                <tr><th class="px-4 py-2">{{ __('workspaces.fields.name') }}</th><th class="px-4 py-2">{{ __('workspaces.fields.type') }}</th><th class="px-4 py-2">{{ __('admin.members_count') }}</th><th class="px-4 py-2">{{ __('admin.created') }}</th></tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($workspaces as $w)
                    <tr>
                        <td class="px-4 py-2">{{ $w->name }}</td>
                        <td class="px-4 py-2">{{ __('workspaces.types.'.$w->type) }}</td>
                        <td class="tabular px-4 py-2">{{ $w->memberships_count }}</td>
                        <td class="px-4 py-2">{{ \App\Modules\Shared\Support\Format::date($w->created_at->toImmutable()) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-card>
    <div class="mt-4">{{ $workspaces->links() }}</div>
@endsection
