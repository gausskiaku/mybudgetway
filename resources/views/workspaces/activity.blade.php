<x-layouts.app :title="__('account.activity.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('account.activity.title') }}</h1>
            <p class="text-sm text-muted">{{ __('account.activity.subtitle') }}</p>
        </div>
    </x-slot:header>

    <form method="GET" class="mb-4 grid grid-cols-2 gap-2 sm:flex sm:items-end" data-testid="activity-filters">
        <x-select name="member" id="act_member" :label="__('ledger.member')" :options="['' => __('activity.all_members')] + $members" :value="$member" />
        <x-select name="type" id="act_type" :label="__('ledger.type')" :options="['' => __('activity.all_types')] + \App\Modules\Insights\Services\ActivityFeed::typeOptions()->all()" :value="$type" />
        <x-button variant="secondary" class="col-span-2 sm:col-span-1">{{ __('activity.filter') }}</x-button>
    </form>

    @if ($logs->isEmpty())
        <x-empty-state icon="clock" :title="__('account.activity.empty')" />
    @else
        <div class="space-y-4" data-testid="activity-days">
            @foreach ($days as $day => $items)
                <section>
                    <h2 class="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">{{ $day }}</h2>
                    <x-card padding="p-0">
                        <ul class="divide-y divide-line text-sm">
                            @foreach ($items as $item)
                                <li class="flex items-start gap-3 px-4 py-2.5 sm:px-5" data-activity-item>
                                    <span class="w-12 shrink-0 tabular text-muted">{{ $item['time'] }}</span>
                                    <span class="min-w-0 flex-1">{{ $item['text'] }}
                                        @if ($item['count'] > 1)<span class="ml-1 rounded-full bg-elevated px-1.5 text-xs text-muted">{{ __('activity.times', ['count' => $item['count']]) }}</span>@endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </x-card>
                </section>
            @endforeach
        </div>
        <p class="mt-2 text-xs text-muted">{{ $timezone }}</p>
        <div class="mt-4">{{ $logs->links() }}</div>
    @endif
</x-layouts.app>
