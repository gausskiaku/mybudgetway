@php use App\Modules\Shared\Support\Format; @endphp
<x-layouts.app :title="__('planning.history')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('planning.history') }}</h1>
            <p class="text-sm text-muted">{{ __('planning.history_subtitle') }}</p>
        </div>
        <x-button variant="ghost" :href="route('workspace.planning', $workspace)" icon="chevron-left">{{ __('nav.planning') }}</x-button>
    </x-slot:header>

    @if ($revisions->isEmpty())
        <x-empty-state icon="clock" :title="__('planning.history_empty')" />
    @else
        <x-card padding="p-0">
            <ul class="divide-y divide-line text-sm">
                @foreach ($revisions as $rev)
                    @php
                        [$kind, $target] = array_pad(explode(':', $rev->line_key), 2, null);
                        $name = $names[$kind][$target] ?? '—';
                    @endphp
                    <li class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 sm:px-5">
                        <span class="w-28 shrink-0 capitalize text-muted">{{ Format::month($rev->month) }}</span>
                        <span class="min-w-0 flex-1 truncate font-medium">{{ $name }}</span>
                        <span class="amount">
                            {{ $rev->old_amount !== null ? Format::money($rev->old_amount, $workspace->currency) : '—' }}
                            →
                            {{ $rev->new_amount !== null ? Format::money($rev->new_amount, $workspace->currency) : __('planning.removed') }}
                        </span>
                        <span class="text-xs text-muted">{{ __('planning.sources.'.$rev->source) }} · {{ $rev->author?->name ?? __('planning.system') }} · {{ $rev->created_at->format('Y-m-d H:i') }}</span>
                    </li>
                @endforeach
            </ul>
        </x-card>
        <div class="mt-4">{{ $revisions->links() }}</div>
    @endif
</x-layouts.app>
