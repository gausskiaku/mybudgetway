@props(['icon' => 'sparkle', 'title', 'text' => null])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center rounded-[16px] border border-dashed border-line px-6 py-12 text-center']) }}>
    <div class="mb-4 flex size-12 items-center justify-center rounded-full bg-accent/15 text-accent">
        <x-icon :name="$icon" class="size-6" />
    </div>
    <h2 class="text-lg font-semibold">{{ $title }}</h2>
    @if ($text)
        <p class="mt-1 max-w-sm text-sm text-muted">{{ $text }}</p>
    @endif
    @if (trim($slot) !== '')
        <div class="mt-5">{{ $slot }}</div>
    @endif
</div>
