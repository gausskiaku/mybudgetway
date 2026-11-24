<x-layouts.app :title="__('account.activity.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('account.activity.title') }}</h1>
            <p class="text-sm text-muted">{{ __('account.activity.subtitle') }}</p>
        </div>
    </x-slot:header>

    @if ($logs->isEmpty())
        <x-empty-state icon="clock" :title="__('account.activity.empty')" />
    @else
        <x-card padding="p-0">
            <ul class="divide-y divide-line text-sm">
                @foreach ($logs as $log)
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2.5 sm:px-5">
                        <span class="w-36 shrink-0 text-muted tabular">{{ $log->created_at->format('Y-m-d H:i') }}</span>
                        <span class="w-32 shrink-0 truncate">{{ $log->user?->name ?? __('account.activity.system') }}</span>
                        <span class="font-mono text-xs">{{ $log->action }}</span>
                        <span class="min-w-0 flex-1 truncate text-xs text-muted">{{ implode(', ', $log->changed_fields ?? []) }}</span>
                    </li>
                @endforeach
            </ul>
        </x-card>
        <div class="mt-4">{{ $logs->links() }}</div>
    @endif
</x-layouts.app>
