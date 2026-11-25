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
       class="rounded-[10px] p-2 text-muted hover:bg-elevated hover:text-fg" aria-label="{{ __('common.previous') }}" rel="prev">
        <x-icon name="chevron-left" class="size-4" />
    </a>
    <span class="min-w-32 px-2 text-center text-sm font-semibold capitalize" aria-live="polite">{{ $label }}</span>
    <a href="{{ route($route, array_merge($params, $query, [$param => $next->format($fmt)])) }}"
       class="rounded-[10px] p-2 text-muted hover:bg-elevated hover:text-fg" aria-label="{{ __('common.next') }}" rel="next">
        <x-icon name="chevron-right" class="size-4" />
    </a>
    @unless ($isCurrent)
        <a href="{{ route($route, array_merge($params, $query, [$param => now()->format($fmt)])) }}"
           class="ml-1 rounded-[10px] px-2 py-1 text-xs font-medium text-mint hover:bg-elevated">{{ $isYear ? __('common.this_year') : __('common.this_month') }}</a>
    @endunless
</nav>
