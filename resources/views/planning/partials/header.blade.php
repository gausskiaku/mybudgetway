{{-- Planning header: title, monthly/annual toggle, period switcher, secondary links --}}
<div>
    <h1 class="text-2xl font-semibold">{{ __('nav.planning') }}</h1>
    <p class="text-sm text-muted">{{ __('planning.subtitle') }}</p>
</div>
<div class="flex flex-wrap items-center gap-2">
    <div class="inline-flex rounded-[12px] border border-line bg-surface p-1 text-sm" role="group" aria-label="{{ __('settings.planning_view') }}">
        <a href="{{ route('workspace.planning', [$workspace, 'view' => 'monthly', 'month' => ($view === 'annual' ? sprintf('%04d-%02d', $year, $year == now()->year ? now()->month : 1) : $month->format('Y-m'))]) }}"
           class="inline-flex min-h-11 items-center rounded-[10px] px-3 sm:min-h-9 {{ $view === 'monthly' ? 'bg-elevated font-semibold' : 'text-muted' }}" @if ($view === 'monthly') aria-current="page" @endif>{{ __('settings.planning_views.monthly') }}</a>
        <a href="{{ route('workspace.planning', [$workspace, 'view' => 'annual', 'year' => $view === 'annual' ? $year : $month->year]) }}"
           class="inline-flex min-h-11 items-center rounded-[10px] px-3 sm:min-h-9 {{ $view === 'annual' ? 'bg-elevated font-semibold' : 'text-muted' }}" @if ($view === 'annual') aria-current="page" @endif>{{ __('settings.planning_views.annual') }}</a>
    </div>
    @if ($view === 'annual')
        <x-month-switcher :month="$yearDate" route="workspace.planning" :params="[$workspace]" param="year" format="year" />
    @else
        <x-month-switcher :month="$month" route="workspace.planning" :params="[$workspace]" />
    @endif
</div>
