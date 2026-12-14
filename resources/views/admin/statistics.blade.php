@extends('admin.layout')
@php
    $n = fn ($v) => $v === null ? '—' : \Illuminate\Support\Number::format($v, locale: app()->getLocale() === 'fr' ? 'fr' : 'en');
    $pct = fn ($v) => $v === null ? '—' : \App\Modules\Shared\Support\Format::percent((string) $v);
    $labels = $s['signups']['series']['labels'];
    $chartLabels = array_map(fn ($l) => match ($s['signups']['series']['unit']) {
        'month' => \Illuminate\Support\Str::ucfirst(\Carbon\CarbonImmutable::parse($l.'-01')->locale(app()->getLocale())->translatedFormat('M y')),
        'week' => __('admin_stats.week_short', ['week' => (int) substr($l, 5)]),
        default => \Carbon\CarbonImmutable::parse($l)->locale(app()->getLocale())->translatedFormat('j M'),
    }, $labels);
    $signupChart = ['type' => 'bar', 'legend' => false, 'labels' => $chartLabels, 'datasets' => [['label' => __('admin_stats.signups'), 'data' => $s['signups']['series']['values'], 'color' => 'actual']]];
    $typeChart = ['type' => 'doughnut', 'legend' => true, 'labels' => array_map(fn ($t) => __('workspaces.types.'.$t), array_keys($s['workspaces']['by_type'])), 'values' => array_values($s['workspaces']['by_type']), 'colors' => ['#39B982', '#5B9BD5', '#E8B04A', '#C678DD', '#8C969E']];
    $tile = 'rounded-xl border border-line/60 bg-card p-4';
@endphp
@section('content')
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.nav.statistics') }}</h1>
            <p class="text-sm text-muted">{{ __('admin_stats.subtitle') }}</p>
        </div>
        <a href="{{ route('admin.statistics.csv', ['period' => $s['period']]) }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-elevated px-4 text-sm hover:bg-line" data-testid="stats-csv"><x-icon name="download" class="size-4" /> {{ __('admin_stats.export_csv') }}</a>
    </div>

    {{-- Period --}}
    <nav class="no-scrollbar mb-5 flex gap-1 overflow-x-auto rounded-lg bg-elevated p-1 text-sm" aria-label="{{ __('admin_stats.period') }}" data-testid="stats-period">
        @foreach (array_keys(\App\Modules\Admin\Statistics::PERIODS) as $p)
            <a href="{{ route('admin.statistics', ['period' => $p]) }}" class="min-h-11 flex-1 whitespace-nowrap rounded-md px-3 py-2.5 text-center {{ $s['period'] === $p ? 'bg-card font-semibold' : 'text-muted' }}" @if ($s['period'] === $p) aria-current="page" @endif>{{ __('admin_stats.periods.'.$p) }}</a>
        @endforeach
    </nav>
    <p class="mb-4 text-xs text-muted">{{ __('admin_stats.range', ['from' => \App\Modules\Shared\Support\Format::date($s['from']), 'to' => \App\Modules\Shared\Support\Format::date($s['to'])]) }}</p>

    {{-- People --}}
    <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-muted">{{ __('admin_stats.people') }}</h2>
    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4" data-testid="stats-users">
        @foreach (['total', 'verified', 'unverified', 'suspended', 'admins', 'multi_workspace'] as $k)
            <div class="{{ $tile }}"><p class="text-xs text-muted">{{ __('admin_stats.users.'.$k) }}</p><p class="tabular text-2xl font-semibold">{{ $n($s['users'][$k]) }}</p></div>
        @endforeach
        <div class="{{ $tile }}"><p class="text-xs text-muted">{{ __('admin_stats.users.verification_rate') }}</p><p class="tabular text-2xl font-semibold">{{ $pct($s['users']['verification_rate']) }}</p></div>
        <div class="{{ $tile }}"><p class="text-xs text-muted">{{ __('admin_stats.active.in_period') }}</p><p class="tabular text-2xl font-semibold">{{ $n($s['active']['in_period']) }}</p></div>
    </div>

    {{-- Activity --}}
    <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-muted">{{ __('admin_stats.activity') }}</h2>
    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4" data-testid="stats-active">
        @foreach (['dau', 'wau', 'mau'] as $k)
            <div class="{{ $tile }}"><p class="text-xs text-muted">{{ __('admin_stats.active.'.$k) }}</p><p class="tabular text-2xl font-semibold">{{ $n($s['active'][$k]) }}</p></div>
        @endforeach
        <div class="{{ $tile }}"><p class="text-xs text-muted">{{ __('admin_stats.active.stickiness') }}</p><p class="tabular text-2xl font-semibold">{{ $pct($s['active']['stickiness']) }}</p><p class="text-xs text-muted">{{ __('admin_stats.active.stickiness_help') }}</p></div>
    </div>

    {{-- Sign-ups --}}
    <div class="mb-6 {{ $tile }}" data-testid="stats-signups">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-semibold">{{ __('admin_stats.signups') }} <span class="text-xs font-normal text-muted">({{ __('admin_stats.per_'.$s['signups']['series']['unit']) }})</span></h2>
            <p class="text-sm"><span class="tabular text-xl font-semibold">{{ $n($s['signups']['count']) }}</span>
                @if ($s['signups']['trend'] !== null)
                    <span class="tabular text-xs {{ $s['signups']['trend'] >= 0 ? 'text-accent' : 'text-danger' }}">{{ $s['signups']['trend'] >= 0 ? '▲' : '▼' }} {{ $pct(abs($s['signups']['trend'])) }}</span>
                    <span class="text-xs text-muted">{{ __('admin_stats.vs_previous', ['count' => $n($s['signups']['previous'])]) }}</span>
                @endif
            </p>
        </div>
        <div class="mt-3 h-48"><canvas data-chart='@json($signupChart)' role="img" aria-label="{{ __('admin_stats.signups') }}"></canvas></div>
    </div>

    {{-- Spaces & invitations --}}
    <div class="mb-6 grid gap-3 lg:grid-cols-2">
        <div class="{{ $tile }}" data-testid="stats-workspaces">
            <h2 class="font-semibold">{{ __('admin_stats.workspaces') }} · {{ $n($s['workspaces']['total']) }}</h2>
            @if ($s['workspaces']['by_type'])
                <div class="mt-3 h-44"><canvas data-chart='@json($typeChart)' role="img" aria-label="{{ __('admin_stats.workspaces') }}"></canvas></div>
            @endif
            <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                @foreach ($s['workspaces']['by_type'] as $type => $count)
                    <div class="flex justify-between gap-2"><dt class="text-muted">{{ __('workspaces.types.'.$type) }}</dt><dd class="tabular">{{ $n($count) }}</dd></div>
                @endforeach
                <div class="col-span-2 flex justify-between gap-2 border-t border-line pt-2"><dt class="text-muted">{{ __('admin_stats.avg_members_shared') }}</dt><dd class="tabular">{{ $n($s['workspaces']['avg_members_shared']) }}</dd></div>
            </dl>
        </div>
        <div class="{{ $tile }}" data-testid="stats-invitations">
            <h2 class="font-semibold">{{ __('admin_stats.invitations') }}</h2>
            <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                @foreach (['sent', 'accepted', 'expired'] as $k)
                    <div><dt class="text-xs text-muted">{{ __('admin_stats.inv.'.$k) }}</dt><dd class="tabular text-xl font-semibold">{{ $n($s['invitations'][$k]) }}</dd></div>
                @endforeach
                <div><dt class="text-xs text-muted">{{ __('admin_stats.inv.acceptance_rate') }}</dt><dd class="tabular text-xl font-semibold">{{ $pct($s['invitations']['acceptance_rate']) }}</dd></div>
            </dl>
        </div>
    </div>

    {{-- Usage (counts only) --}}
    <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-muted">{{ __('admin_stats.usage') }}</h2>
    <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-4" data-testid="stats-usage">
        @foreach ($s['usage'] as $k => $count)
            <div class="{{ $tile }}"><p class="text-xs text-muted">{{ __('admin_stats.use.'.$k) }}</p><p class="tabular text-xl font-semibold">{{ $n($count) }}</p></div>
        @endforeach
    </div>

    {{-- Feature adoption --}}
    <div class="mb-6 {{ $tile }}" data-testid="stats-adoption">
        <h2 class="font-semibold">{{ __('admin_stats.adoption') }}</h2>
        <p class="text-xs text-muted">{{ __('admin_stats.adoption_help') }}</p>
        <ul class="mt-3 space-y-3 text-sm">
            @foreach ($s['adoption'] as $feature => $a)
                <li>
                    <div class="flex justify-between gap-2"><span>{{ __('admin_stats.features.'.$feature) }}</span><span class="tabular">{{ $pct($a['pct']) }} <span class="text-xs text-muted">({{ $n($a['users']) }})</span></span></div>
                    <x-progress class="mt-1" :pct="$a['pct'] ?? 0" status="normal" :label="__('admin_stats.features.'.$feature)" />
                </li>
            @endforeach
        </ul>
    </div>

    {{-- Languages, currencies, app installs, contact --}}
    <div class="mb-6 grid gap-3 lg:grid-cols-4">
        @foreach (['languages', 'currencies'] as $section)
            <div class="{{ $tile }}" data-testid="stats-{{ $section }}">
                <h2 class="font-semibold">{{ __('admin_stats.'.$section) }}</h2>
                <dl class="mt-2 space-y-1 text-sm">
                    @forelse ($s[$section] as $code => $count)
                        <div class="flex justify-between gap-2"><dt>{{ strtoupper((string) $code) }}</dt><dd class="tabular">{{ $n($count) }}</dd></div>
                    @empty
                        <p class="text-muted">—</p>
                    @endforelse
                </dl>
            </div>
        @endforeach
        <div class="{{ $tile }}" data-testid="stats-pwa">
            <h2 class="font-semibold">{{ __('admin_stats.pwa') }}</h2>
            <p class="mt-2 text-sm text-muted">{{ __('admin_stats.pwa_not_tracked') }}</p>
        </div>
        <div class="{{ $tile }}" data-testid="stats-contact">
            <h2 class="font-semibold">{{ __('admin_stats.contact') }}</h2>
            <dl class="mt-2 space-y-1 text-sm">
                @foreach (['received', 'handled', 'open'] as $k)
                    <div class="flex justify-between gap-2"><dt class="text-muted">{{ __('admin_stats.contact_'.$k) }}</dt><dd class="tabular">{{ $n($s['contact'][$k]) }}</dd></div>
                @endforeach
            </dl>
        </div>
    </div>

    {{-- Retention by sign-up month --}}
    <div class="{{ $tile }}" data-testid="stats-cohorts">
        <h2 class="font-semibold">{{ __('admin_stats.cohorts') }}</h2>
        <p class="text-xs text-muted">{{ __('admin_stats.cohorts_help') }}</p>
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-xs sm:text-sm" data-testid="cohort-table">
                <thead><tr class="text-left text-xs text-muted">
                    <th class="py-1 pr-1 font-medium">{{ __('admin_stats.cohort_month') }}</th>
                    <th class="py-1 pr-1 text-right font-medium">{{ __('admin_stats.cohort_size') }}</th>
                    @for ($k = 0; $k <= 5; $k++)<th class="py-1 pr-1 text-right font-medium">M{{ $k }}</th>@endfor
                </tr></thead>
                <tbody>
                    @foreach ($s['cohorts'] as $c)
                        <tr class="border-t border-line">
                            <td class="whitespace-nowrap py-1.5 pr-1 capitalize">{{ \Carbon\CarbonImmutable::parse($c['month'].'-01')->locale(app()->getLocale())->translatedFormat('M y') }}</td>
                            <td class="tabular whitespace-nowrap py-1.5 pr-1 text-right">{{ $n($c['size']) }}</td>
                            @foreach ($c['retention'] as $v)
                                <td class="tabular whitespace-nowrap py-1.5 pr-1 text-right {{ $v === null ? 'text-muted' : '' }}">{{ $v === null ? '·' : $pct($v) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @include('admin.partials.open-source-stats')
@endsection
