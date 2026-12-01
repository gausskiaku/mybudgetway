@props(['month', 'route', 'params' => [], 'param' => 'month', 'format' => 'month'])
{{-- $month: CarbonImmutable (first day of month). Links keep other query params. --}}
@php
    $isYear = $format === 'year';
    $prev = $isYear ? $month->subYear() : $month->subMonth();
    $next = $isYear ? $month->addYear() : $month->addMonth();
    $fmt = $isYear ? 'Y' : 'Y-m';
    $query = request()->except($param);
    $label = $isYear ? $month->format('Y') : \App\Modules\Shared\Support\Format::month($month);
    $isCurrent = $isYear ? $month->year === now()->year : $month->format('Y-m') === now()->format('Y-m');
@endphp
<nav {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-[12px] bg-surface border border-line p-1']) }} aria-label="{{ __('common.period') }}">
    <a href="{{ route($route, array_merge($params, $query, [$param => $prev->format($fmt)])) }}"
       class="flex size-11 items-center justify-center rounded-[10px] text-muted sm:size-9 hover:bg-elevated hover:text-fg" aria-label="{{ __('common.previous') }}" rel="prev">
        <x-icon name="chevron-left" class="size-4" />
    </a>
    <span class="min-w-32 px-2 text-center text-sm font-semibold capitalize" aria-live="polite">{{ $label }}</span>
    <a href="{{ route($route, array_merge($params, $query, [$param => $next->format($fmt)])) }}"
       class="flex size-11 items-center justify-center rounded-[10px] text-muted sm:size-9 hover:bg-elevated hover:text-fg" aria-label="{{ __('common.next') }}" rel="next">
        <x-icon name="chevron-right" class="size-4" />
    </a>
    @unless ($isCurrent)
        <a href="{{ route($route, array_merge($params, $query, [$param => now()->format($fmt)])) }}"
           class="ml-1 inline-flex min-h-11 items-center rounded-[10px] px-2 text-xs sm:min-h-9 font-medium text-mint hover:bg-elevated">{{ $isYear ? __('common.this_year') : __('common.this_month') }}</a>
    @endunless
</nav>
