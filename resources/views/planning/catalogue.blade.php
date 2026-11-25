@php
    use App\Modules\Planning\Services\LineCatalogue;
    $monthNames = collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => \Illuminate\Support\Str::ucfirst(\Carbon\CarbonImmutable::create(2000, $m, 1)->locale(app()->getLocale())->translatedFormat('F'))])->all();
@endphp
<x-layouts.app :title="__('catalogue.title')" :workspace="$workspace">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('catalogue.title') }}</h1>
            <p class="text-sm text-muted">{{ __('catalogue.subtitle') }}</p>
        </div>
        <x-button variant="ghost" :href="route('workspace.planning', $workspace)" icon="chevron-left">{{ __('nav.planning') }}</x-button>
    </x-slot:header>

    <form method="POST" action="{{ route('workspace.planning.catalogue.store', $workspace) }}" class="space-y-4 pb-28" data-testid="catalogue-form"
          x-data="catalogueForm" x-on:submit="check($event)">
        @csrf
        <input type="hidden" name="month" value="{{ $month }}">
        <p class="text-xs text-muted">{{ __('planning.savings_explained') }}</p>
        @unless ($precheck)
            <p class="text-xs text-muted" data-testid="catalogue-no-precheck">{{ __('catalogue.no_precheck') }}</p>
        @endunless
        @foreach (LineCatalogue::GROUPS as $group => $items)
            @php($visible = array_filter($items, fn ($def, $key) => ! ($def[3] === 'savings' && isset($existing[$key])), ARRAY_FILTER_USE_BOTH))
            @continue(empty($visible))
            <x-card :title="__('catalogue.groups.'.$group)">
                <ul class="space-y-3">
                    @foreach ($visible as $key => [$icon, $essential, $frequency, $kind, $checked])
                        @php($exists = isset($existing[$key]))
                        @php($maybe = $probable[$key] ?? null)
                        <li class="space-y-1" data-line x-data="{ on: @js($precheck && $checked && ! $exists && ! $maybe) }" data-testid="catalogue-{{ $key }}">
                            <div class="flex flex-wrap items-center gap-2">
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
                                        {{-- Typing an amount checks the line. --}}
                                        <input name="items[{{ $key }}][amount]" inputmode="decimal" placeholder="0" data-amount
                                               x-on:input="on = $event.target.value.trim() !== ''"
                                               class="amount h-10 w-24 rounded-[10px] border border-line bg-surface px-2 text-right text-sm" aria-label="{{ __('planning.planned_amount') }} — {{ __('catalogue.items.'.$key) }}">
                                        <span class="w-16 text-[11px] text-muted">{{ __('catalogue.'.$frequency) }}</span>
                                    </span>
                                @endif
                            </div>
                            @if (! $exists && $maybe)
                                <p class="pl-9 text-xs text-warning" data-testid="probable-{{ $key }}">{{ __('catalogue.probable', ['name' => $maybe]) }}</p>
                            @endif
                            @if (! $exists && $frequency === 'annual' && $kind === 'expense')
                                <div class="flex flex-wrap items-center gap-2 pl-9 text-xs text-muted" x-show="on" x-cloak>
                                    <label for="due_{{ $key }}">{{ __('catalogue.due_month') }}</label>
                                    <select id="due_{{ $key }}" name="items[{{ $key }}][due_month]" class="h-10 rounded-[10px] border border-line bg-surface px-2 text-sm text-fg">
                                        @foreach ($monthNames as $m => $label)
                                            <option value="{{ $m }}" @selected($m === $defaultDue)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <span>{{ __('catalogue.annual_spread') }}</span>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-card>
        @endforeach
        <x-card :title="__('catalogue.custom')">
            <ul class="space-y-2">
                @for ($i = 0; $i < 3; $i++)
                    <li class="flex gap-2" data-custom>
                        <input name="custom[{{ $i }}][name]" maxlength="60" placeholder="{{ __('catalogue.custom_name') }}" data-name class="h-10 min-w-0 flex-1 rounded-[10px] border border-line bg-surface px-2 text-sm" aria-label="{{ __('catalogue.custom_name') }} {{ $i + 1 }}">
                        <input name="custom[{{ $i }}][amount]" inputmode="decimal" placeholder="0" data-amount class="amount h-10 w-24 rounded-[10px] border border-line bg-surface px-2 text-right text-sm" aria-label="{{ __('planning.planned_amount') }} {{ $i + 1 }}">
                    </li>
                @endfor
            </ul>
        </x-card>
        <div class="sticky bottom-[calc(5.5rem+env(safe-area-inset-bottom))] z-20 lg:bottom-4">
            <x-button size="lg" icon="check" class="w-full shadow-lg">{{ __('catalogue.create') }}</x-button>
        </div>

        {{-- Checked lines without an amount: confirm (default = do not create them). --}}
        <div x-show="asking" x-cloak class="fixed inset-0 z-50 flex items-end justify-center sm:items-center" role="alertdialog" aria-modal="true" aria-labelledby="empty-lines-title" data-testid="empty-lines-confirm"
             x-on:keydown.escape.window="asking = false">
            <div class="absolute inset-0 bg-black/60" x-on:click="asking = false"></div>
            <div class="relative w-full space-y-4 rounded-t-[20px] border border-line bg-surface p-5 safe-bottom sm:max-w-md sm:rounded-[16px]">
                <h2 id="empty-lines-title" class="text-lg font-semibold">{{ __('catalogue.empty_title') }}</h2>
                <p class="text-sm"><span x-text="emptyCount"></span> {{ __('catalogue.empty_body') }}</p>
                <div class="grid gap-2">
                    <button type="submit" name="empty_lines" value="skip" data-default-choice class="min-h-11 rounded-[12px] bg-accent px-4 text-sm font-semibold text-accent-contrast">{{ __('catalogue.empty_skip') }}</button>
                    <button type="submit" name="empty_lines" value="create" class="min-h-11 rounded-[12px] border border-line px-4 text-sm">{{ __('catalogue.empty_create') }}</button>
                    <button type="button" x-on:click="asking = false" class="min-h-11 rounded-[12px] px-4 text-sm text-muted">{{ __('catalogue.empty_back') }}</button>
                </div>
            </div>
        </div>
    </form>
</x-layouts.app>
