@php use App\Modules\Shared\Support\Format; @endphp
<x-layouts.app :title="__('nav.whatif')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('nav.whatif') }}</h1>
            <p class="text-sm text-muted">{{ __('scenarios.subtitle') }}</p>
        </div>
        @if ($scenarios->count() > 1)
            <x-button variant="secondary" :href="route('workspace.whatif.compare', [$workspace, 'ids' => $scenarios->take(3)->pluck('public_id')->all()])" icon="chart">{{ __('scenarios.compare') }}</x-button>
        @endif
    </x-slot:header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            @forelse ($scenarios as $s)
                <x-card>
                    <div class="flex flex-wrap items-center gap-3">
                        <a href="{{ route('workspace.whatif.show', [$workspace, $s]) }}" class="min-w-0 flex-1">
                            <p class="truncate font-semibold hover:underline">{{ $s->name }}</p>
                            <p class="text-xs text-muted">
                                {{ trans_choice('scenarios.changes_count', $s->changes_count, ['count' => $s->changes_count]) }}
                                · {{ __('scenarios.from_month', ['month' => Format::month($s->start_month)]) }}
                                · {{ trans_choice('scenarios.months', $s->horizon_months, ['count' => $s->horizon_months]) }}
                                @if ($s->status === 'applied') · <span class="text-accent">{{ __('scenarios.applied_on', ['date' => Format::date($s->applied_at->toImmutable())]) }}</span> @endif
                            </p>
                        </a>
                        @if ($canEdit)
                            <form method="POST" action="{{ route('workspace.whatif.duplicate', [$workspace, $s]) }}">@csrf
                                <button class="tap inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-muted hover:bg-elevated hover:text-fg" aria-label="{{ __('common.duplicate') }}"><x-icon name="copy" class="size-4" /></button>
                            </form>
                            <form method="POST" data-confirm="{{ __('common.dialog.irreversible') }}" action="{{ route('workspace.whatif.destroy', [$workspace, $s]) }}">@csrf @method('DELETE')
                                <button class="tap inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-muted hover:bg-elevated hover:text-danger" aria-label="{{ __('common.delete') }}"><x-icon name="trash" class="size-4" /></button>
                            </form>
                        @endif
                    </div>
                </x-card>
            @empty
                <x-empty-state icon="whatif" :title="__('scenarios.empty_title')" :text="__('scenarios.empty_text')" />
            @endforelse
        </div>

        @if ($canEdit)
            <x-card :title="__('scenarios.new')">
                <form method="POST" action="{{ route('workspace.whatif.store', $workspace) }}" class="space-y-3" x-data="{ template: '', name: @js(old('name', '')), names: @js(collect($templates)->mapWithKeys(fn ($t) => [$t => __('scenarios.templates.'.$t)])->all()) }"
                      x-init="$watch('template', t => { if (t && (name.trim() === '' || Object.values(names).includes(name))) { name = names[t]; } })">
                    @csrf
                    <fieldset>
                        <legend class="mb-2 text-sm font-medium">{{ __('scenarios.start_from') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            <label class="cursor-pointer"><input type="radio" name="template" value="" x-model="template" class="peer sr-only" checked>
                                <span class="inline-block rounded-full border border-line px-3 py-1.5 text-sm peer-checked:border-accent peer-checked:text-accent">{{ __('scenarios.blank') }}</span></label>
                            @foreach ($templates as $t)
                                <label class="cursor-pointer"><input type="radio" name="template" value="{{ $t }}" x-model="template" class="peer sr-only">
                                    <span class="inline-block rounded-full border border-line px-3 py-1.5 text-sm peer-checked:border-accent peer-checked:text-accent">{{ __('scenarios.templates.'.$t) }}</span></label>
                            @endforeach
                        </div>
                    </fieldset>
                    <x-input name="name" id="s_name" :label="__('workspaces.fields.name')" :placeholder="__('scenarios.name_placeholder')" x-model="name" maxlength="80" />
                    <div class="grid grid-cols-2 gap-3">
                        <x-input name="start_month" id="s_start" type="month" :label="__('scenarios.start_month')" :value="now()->format('Y-m')" required />
                        <x-select name="horizon_months" id="s_horizon" :label="__('scenarios.horizon')" value="12" :options="collect(\App\Modules\Scenarios\Models\Scenario::HORIZONS)->mapWithKeys(fn ($h) => [$h => trans_choice('scenarios.months', $h, ['count' => $h])])->all()" />
                    </div>
                    <x-button class="w-full" icon="plus">{{ __('scenarios.create') }}</x-button>
                </form>
            </x-card>
        @endif
    </div>
</x-layouts.app>
