@props(['variant' => 'primary', 'href' => null, 'type' => 'submit', 'size' => 'md', 'icon' => null])
@php
    $base = 'inline-flex items-center justify-center gap-2 rounded-[12px] font-medium transition-colors duration-150 disabled:opacity-50 disabled:cursor-not-allowed select-none';
    $sizes = ['sm' => 'min-h-11 px-3 text-sm sm:min-h-9', 'md' => 'h-11 px-4 text-sm', 'lg' => 'h-12 px-5 text-base'];
    $variants = [
        'primary' => 'bg-accent text-accent-contrast hover:brightness-110',
        'secondary' => 'bg-elevated text-fg hover:bg-line',
        'ghost' => 'bg-transparent text-fg hover:bg-elevated',
        'danger' => 'bg-danger/15 text-danger hover:bg-danger/25',
    ];
    $classes = $base.' '.($sizes[$size] ?? $sizes['md']).' '.($variants[$variant] ?? $variants['primary']);
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-icon :name="$icon" class="size-4" />@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-icon :name="$icon" class="size-4" />@endif
        {{ $slot }}
    </button>
@endif
