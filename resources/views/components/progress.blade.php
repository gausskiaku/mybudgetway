@props(['pct' => 0, 'status' => 'normal', 'label' => null])
@php
    $num = is_numeric($pct) ? (float) $pct : 0; // display width only
    $width = max(0, min(100, $num));
    $color = match ($status) {
        'warning' => 'bg-warning',
        'exceeded', 'unplanned' => 'bg-exceeded',
        'full' => 'bg-accent/60',
        default => 'bg-accent',
    };
@endphp
<div {{ $attributes->merge(['class' => 'w-full']) }}>
    <div class="h-1.5 w-full overflow-hidden rounded-full bg-elevated"
         role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) round($width) }}"
         @if ($label) aria-label="{{ $label }}" @endif>
        <div class="progress-fill h-full rounded-full {{ $color }}" style="--pct: {{ $width }}%"></div>
    </div>
</div>
