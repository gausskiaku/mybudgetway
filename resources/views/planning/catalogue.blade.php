@php use App\Modules\Planning\Services\LineCatalogue; @endphp
<x-layouts.app :title="__('catalogue.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('catalogue.title') }}</h1>
            <p class="text-sm text-muted">{{ __('catalogue.subtitle') }}</p>
        </div>
        <x-button variant="ghost" :href="route('workspace.planning', $workspace)" icon="chevron-left">{{ __('nav.planning') }}</x-button>
    </x-slot:header>

    <form method="POST" action="{{ route('workspace.planning.catalogue.store', $workspace) }}" class="space-y-4 pb-28" data-testid="catalogue-form">
        @csrf
        <input type="hidden" name="month" value="{{ $month }}">
        <p class="text-xs text-muted">{{ __('planning.savings_explained') }}</p>
        @foreach (LineCatalogue::GROUPS as $group => $items)
            <x-card :title="__('catalogue.groups.'.$group)">
                <ul class="space-y-2">
                    @foreach ($items as $key => [$icon, $essential, $frequency, $kind, $checked])
                        @php($exists = isset($existing[$key]))
                        <li class="flex flex-wrap items-center gap-2" x-data="{ on: @js($checked && ! $exists) }">
                            <label class="flex min-h-11 items-center gap-2">
                                <input type="checkbox" name="items[{{ $key }}][on]" value="1" x-model="on" @disabled($exists) class="size-5 accent-[var(--c-accent)]" aria-label="{{ __('catalogue.items.'.$key) }}">
                                <x-icon :name="$icon" class="size-4 text-muted" />
                            </label>
                            <input name="items[{{ $key }}][name]" value="{{ __('catalogue.items.'.$key) }}" maxlength="60" @disabled($exists)
                                   class="h-10 min-w-[12rem] flex-1 rounded-[10px] border border-line bg-surface px-2 text-sm" aria-label="{{ __('catalogue.custom_name') }} — {{ __('catalogue.items.'.$key) }}">
                            @if ($exists)
                                <span class="text-xs text-muted">{{ __('catalogue.exists') }}</span>
                            @else
                                <span class="ml-auto flex items-center gap-1">
                                    <input name="items[{{ $key }}][amount]" inputmode="decimal" placeholder="0" x-bind:disabled="! on"
                                           class="amount h-10 w-24 rounded-[10px] border border-line bg-surface px-2 text-right text-sm disabled:opacity-40" aria-label="{{ __('planning.planned_amount') }} — {{ __('catalogue.items.'.$key) }}">
                                    <span class="w-16 text-[11px] text-muted">{{ __('catalogue.'.$frequency) }}</span>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-card>
        @endforeach
        <x-card :title="__('catalogue.custom')">
            <ul class="space-y-2">
                @for ($i = 0; $i < 3; $i++)
                    <li class="flex gap-2">
                        <input name="custom[{{ $i }}][name]" maxlength="60" placeholder="{{ __('catalogue.custom_name') }}" class="h-10 min-w-0 flex-1 rounded-[10px] border border-line bg-surface px-2 text-sm" aria-label="{{ __('catalogue.custom_name') }} {{ $i + 1 }}">
                        <input name="custom[{{ $i }}][amount]" inputmode="decimal" placeholder="0" class="amount h-10 w-24 rounded-[10px] border border-line bg-surface px-2 text-right text-sm" aria-label="{{ __('planning.planned_amount') }} {{ $i + 1 }}">
                    </li>
                @endfor
            </ul>
        </x-card>
        <div class="sticky bottom-[calc(5.5rem+env(safe-area-inset-bottom))] z-20 lg:bottom-4">
            <x-button size="lg" icon="check" class="w-full shadow-lg">{{ __('catalogue.create') }}</x-button>
        </div>
    </form>
</x-layouts.app>
