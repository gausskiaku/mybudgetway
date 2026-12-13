@props(['variant' => 'primary', 'href' => null, 'type' => 'submit', 'size' => 'md', 'icon' => null])
@php
    $base = 'inline-flex items-center justify-center gap-2 rounded-lg font-semibold tracking-[-0.005em] transition duration-150 ease-out disabled:opacity-50 disabled:cursor-not-allowed select-none';
    $sizes = ['sm' => 'min-h-11 px-3 text-sm sm:min-h-9', 'md' => 'h-11 px-4 text-sm', 'lg' => 'h-12 px-5 text-base'];
    $variants = [
        'primary' => 'bg-accent text-accent-contrast shadow-[inset_0_-1px_0_rgb(0_0_0/0.18)] hover:brightness-[1.08] hover:-translate-y-px',
        'secondary' => 'border border-line-strong bg-card text-fg hover:border-fg/40 hover:bg-surface',
        'ghost' => 'bg-transparent text-fg hover:bg-elevated',
        'danger' => 'border border-danger/30 bg-danger/10 text-danger hover:bg-danger/15',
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
