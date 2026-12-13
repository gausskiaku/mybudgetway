@props(['status' => 'normal'])
@php
    $map = [
        'normal' => ['bg-accent/15 text-accent', 'check'],
        'warning' => ['bg-warning/15 text-warning', 'alert'],
        'full' => ['bg-[#5B9BD5]/20 text-fg', 'check'],
        'exceeded' => ['bg-exceeded text-on-exceeded font-semibold', 'alert'],
        'unplanned' => ['bg-exceeded text-on-exceeded font-semibold', 'info'],
        'none' => ['bg-elevated text-muted', 'info'],
    ];
    [$classes, $icon] = $map[$status] ?? $map['none'];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium '.$classes]) }}>
    <x-icon :name="$icon" class="size-3.5" />
    {{ __('finance.status.'.$status) }}
</span>
