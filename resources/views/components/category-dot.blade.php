@props(['category' => null, 'size' => 'size-9'])
@php
    $color = $category?->color ?? '#8C969E';
    $icon = $category?->icon ?? 'dots';
@endphp
<span {{ $attributes->merge(['class' => 'flex shrink-0 items-center justify-center rounded-[12px] '.$size]) }} style="background: {{ $color }}26; color: {{ $color }}">
    <x-icon :name="$icon" class="size-[18px]" />
</span>
