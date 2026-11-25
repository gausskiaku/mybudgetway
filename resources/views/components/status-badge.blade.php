@props(['status' => 'normal'])
@php
    $map = [
        'normal' => ['bg-accent/15 text-accent', 'check'],
        'warning' => ['bg-warning/15 text-warning', 'alert'],
        'exceeded' => ['bg-danger/15 text-danger', 'alert'],
        'unplanned' => ['bg-danger/15 text-danger', 'info'],
        'none' => ['bg-elevated text-muted', 'info'],
    ];
    [$classes, $icon] = $map[$status] ?? $map['none'];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium '.$classes]) }}>
    <x-icon :name="$icon" class="size-3.5" />
    {{ __('finance.status.'.$status) }}
</span>
