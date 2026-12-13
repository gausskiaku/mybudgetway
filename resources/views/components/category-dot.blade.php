@props(['category' => null, 'size' => 'size-9'])
@php
    $color = $category?->color ?? '#8C969E';
    $icon = $category?->icon ?? 'dots';
@endphp
<span {{ $attributes->merge(['class' => 'flex shrink-0 items-center justify-center rounded-lg '.$size]) }} style="background: color-mix(in srgb, {{ $color }} 16%, transparent); color: color-mix(in srgb, {{ $color }} 72%, var(--c-text))">
    <x-icon :name="$icon" class="size-[18px]" />
</span>
