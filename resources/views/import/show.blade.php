@php use App\Modules\Shared\Support\Format; $cur = $workspace->currency; $s = $batch->summary ?? []; @endphp
<x-layouts.app :title="__('import.preview_title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ $preview ? __('import.preview_title') : __('import.batch_title') }}</h1>
            <p class="text-sm text-muted">{{ __('import.kinds.'.$batch->kind) }} · {{ strtoupper($batch->source) }} · {{ __('import.statuses.'.$batch->status) }}</p>
        </div>
        <x-button variant="ghost" :href="route('workspace.import', $workspace)" icon="chevron-left">{{ __('import.title') }}</x-button>
    </x-slot:header>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach (['rows', 'labels', 'months', 'skipped'] as $k)
            <x-card><p class="text-xs text-muted">{{ __('import.summary.'.$k) }}</p><p class="tabular text-xl font-semibold">{{ $s[$k] ?? 0 }}</p></x-card>
        @endforeach
    </div>
    @if (($s['before_start'] ?? 0) > 0)
        <p class="mb-4 rounded-[12px] bg-warning/10 px-3 py-2 text-sm text-warning">{{ __('import.before_start_skipped', ['count' => $s['before_start']]) }}</p>
    @endif

    @if ($preview)
        <form method="POST" action="{{ route('workspace.import.confirm', [$workspace, $batch]) }}" class="space-y-6">
            @csrf
            <x-card :title="__('import.matching')" :subtitle="__('import.matching_hint')" padding="p-0">
                <ul class="divide-y divide-line">
                    @foreach ($preview['labels'] as $i => $l)
                        <li class="flex flex-wrap items-center gap-3 px-4 py-3 sm:px-5">
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium">{{ $l['label'] }}</p>
                                <p class="amount text-xs text-muted">{{ trans_choice('import.cells', $l['count'], ['count' => $l['count']]) }} · {{ Format::money($l['total'], $cur) }}</p>
                            </div>
                            <label class="sr-only" for="map_{{ $i }}">{{ __('import.category_for', ['label' => $l['label']]) }}</label>
                            <select id="map_{{ $i }}" name="mapping[{{ $l['label'] }}]" class="h-10 w-full rounded-[10px] border border-line bg-surface px-2 text-sm sm:w-64">
                                <option value="new" @selected($l['suggested'] === 'new')>{{ __('import.create_category', ['name' => $l['label']]) }}</option>
                                <option value="skip">{{ __('import.skip') }}</option>
                                @foreach ($preview['categories'] as $c)
                                    <option value="{{ $c->public_id }}" @selected($l['suggested'] === $c->public_id)>{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </li>
                    @endforeach
                </ul>
            </x-card>

            @if ($batch->kind === 'actual' && ! empty($preview['members']))
                @if ($workspace->type !== 'personal')
                <x-card :title="__('import.members')">
                    <div class="space-y-2">
                        @foreach ($preview['members'] as $i => $label)
                            <div class="flex flex-wrap items-center gap-3">
                                <span class="min-w-0 flex-1 truncate text-sm">{{ $label }}</span>
                                <label class="sr-only" for="mem_{{ $i }}">{{ __('import.member_for', ['label' => $label]) }}</label>
                                <select id="mem_{{ $i }}" name="members[{{ $label }}]" class="h-10 rounded-[10px] border border-line bg-surface px-2 text-sm">
                                    <option value="shared">{{ __('finance.shared') }}</option>
                                    @foreach ($members as $pid => $name)
                                        <option value="{{ $pid }}" @selected(($memberGuess[$label] ?? null) === $pid)>{{ $name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    </div>
                </x-card>
                @endif
            @endif

            <x-card :title="__('import.by_month')" padding="p-0">
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-line">
                        @foreach ($preview['months'] as $month => $total)
                            <tr><td class="px-4 py-2 capitalize sm:px-5">{{ Format::month($month.'-01') }}</td><td class="amount px-4 py-2 text-right sm:px-5">{{ Format::money($total, $cur) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </x-card>

            <div class="space-y-3">
                <p class="text-sm text-muted">{{ $batch->kind === 'plan' ? __('import.confirm_plan_hint') : __('import.confirm_actual_hint') }}</p>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="confirm" value="1" required class="accent-[var(--c-accent)]"> {{ __('import.confirm_label') }}</label>
                @error('confirm')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                <div class="flex flex-wrap gap-2">
                    <x-button>{{ __('import.confirm_action') }}</x-button>
                </div>
            </div>
        </form>
        <form method="POST" action="{{ route('workspace.import.destroy', [$workspace, $batch]) }}" class="mt-3">
            @csrf @method('DELETE')
            <x-button variant="ghost" size="sm">{{ __('common.cancel') }}</x-button>
        </form>
    @else
        <x-card>
            <p class="text-sm">{{ trans_choice('import.done', $s['written'] ?? 0, ['count' => $s['written'] ?? 0]) }}</p>
            @if ($batch->status === 'done')
                <form method="POST" action="{{ route('workspace.import.undo', [$workspace, $batch]) }}" class="mt-3">@csrf
                    <x-button variant="secondary" icon="undo">{{ __('import.undo_all') }}</x-button>
                </form>
            @endif
        </x-card>
    @endif
</x-layouts.app>
