@props(['icon' => 'sparkle', 'title', 'text' => null])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center rounded-xl border border-dashed border-line-strong bg-surface/60 px-6 py-12 text-center']) }}>
    <x-icon :name="$icon" class="mb-4 size-7 text-muted" />
    <h2 class="font-display text-xl font-semibold text-ink">{{ $title }}</h2>
    @if ($text)
        <p class="mt-1.5 max-w-sm text-sm leading-relaxed text-muted">{{ $text }}</p>
    @endif
    @if (trim($slot) !== '')
        <div class="mt-6">{{ $slot }}</div>
    @endif
</div>
