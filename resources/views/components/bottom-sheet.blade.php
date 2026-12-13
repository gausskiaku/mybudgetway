@props(['name', 'title' => null])
{{-- Bottom sheet on mobile, centered dialog on desktop. Open with: $dispatch('open-sheet', 'name') --}}
<div x-data="sheet(@js($name))" x-cloak x-show="open" x-on:keydown.escape.window="hide()"
     class="sheet-viewport fixed inset-x-0 z-50 flex items-end justify-center sm:items-center"
     role="dialog" aria-modal="true" @if ($title) aria-label="{{ $title }}" @endif>
    <div class="absolute inset-0 bg-[rgb(var(--c-shadow)/0.45)] backdrop-blur-[2px] fade-enter" x-on:click="hide()"></div>
    <div x-show="open" x-transition.opacity.duration.150ms data-sheet-panel
         {{ $attributes->merge(['class' => 'relative w-full overflow-y-auto rounded-t-2xl sm:rounded-xl bg-card border border-line shadow-2xl p-5 safe-bottom sm:max-w-lg']) }}>
        <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-line sm:hidden" aria-hidden="true"></div>
        @if ($title)
            <div class="sticky -top-5 z-10 -mx-5 -mt-5 mb-4 flex items-center justify-between border-b border-line bg-card px-5 pb-3 pt-5">
                <h2 class="font-display text-xl font-semibold text-ink">{{ $title }}</h2>
                <button type="button" x-on:click="hide()" data-sheet-close class="-mr-2 flex size-11 items-center justify-center rounded-full text-muted hover:bg-elevated" aria-label="{{ __('common.close') }}">
                    <x-icon name="x" />
                </button>
            </div>
        @endif
        {{ $slot }}
    </div>
</div>
