@props(['name', 'title' => null])
{{-- Bottom sheet on mobile, centered dialog on desktop. Open with: $dispatch('open-sheet', 'name') --}}
<div x-data="sheet(@js($name))" x-cloak x-show="open" x-on:keydown.escape.window="hide()"
     class="fixed inset-0 z-50 flex items-end justify-center sm:items-center"
     role="dialog" aria-modal="true" @if ($title) aria-label="{{ $title }}" @endif>
    <div class="absolute inset-0 bg-black/60 fade-enter" x-on:click="hide()"></div>
    <div x-show="open" x-transition.opacity.duration.150ms
         {{ $attributes->merge(['class' => 'relative w-full max-h-[90vh] overflow-y-auto rounded-t-[20px] sm:rounded-[16px] bg-surface border border-line p-5 safe-bottom sm:max-w-lg']) }}>
        <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-line sm:hidden" aria-hidden="true"></div>
        @if ($title)
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold">{{ $title }}</h2>
                <button type="button" x-on:click="hide()" class="rounded-full p-1.5 text-muted hover:bg-elevated" aria-label="{{ __('common.close') }}">
                    <x-icon name="x" />
                </button>
            </div>
        @endif
        {{ $slot }}
    </div>
</div>
