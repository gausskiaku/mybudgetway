@props(['pct' => '0', 'size' => 88, 'label' => null])
@php
    // Geometry only (display); the percentage itself is an exact string from the engine.
    $value = max(0, min(100, (float) $pct));
    $r = 40;
    $c = 2 * M_PI * $r;
    $dash = $c * $value / 100;
@endphp
<div {{ $attributes->merge(['class' => 'relative shrink-0']) }} style="width: {{ $size }}px; height: {{ $size }}px" role="img" aria-label="{{ $label ?? (int) $value.' %' }}">
    <svg viewBox="0 0 100 100" class="size-full -rotate-90">
        <circle cx="50" cy="50" r="{{ $r }}" fill="none" stroke="var(--c-elevated)" stroke-width="10" />
        <circle cx="50" cy="50" r="{{ $r }}" fill="none" stroke="var(--c-accent)" stroke-width="10" stroke-linecap="round"
                stroke-dasharray="{{ number_format($dash, 2, '.', '') }} {{ number_format($c, 2, '.', '') }}" />
    </svg>
    <span class="amount absolute inset-0 flex items-center justify-center text-sm font-semibold">{{ \App\Modules\Shared\Support\Format::percent($pct) }}</span>
</div>
