{{-- Open source: GitHub's own counters for the repository. Nothing comes from the copies people run at home. --}}
@php($os = app(\App\Modules\Platform\OpenSourceStats::class)->get())
@if ($os)
    @php($n = fn ($v) => $v === null ? '—' : \Illuminate\Support\Number::format($v, locale: app()->getLocale() === 'fr' ? 'fr' : 'en'))
    @php($tile = 'rounded-[16px] border border-line/60 bg-card p-4')
    <section class="mt-8" data-testid="stats-open-source">
        <div class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-sm font-semibold uppercase tracking-wide text-muted">{{ __('open_source_stats.title') }}</h2>
            <a href="https://github.com/{{ $os['repository'] }}" class="text-xs text-muted underline-offset-2 hover:underline" rel="noopener">github.com/{{ $os['repository'] }}</a>
        </div>
        @if (! $os['ok'])
            <p class="{{ $tile }} text-sm text-muted">{{ __('open_source_stats.unavailable') }}</p>
        @else
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="{{ $tile }}"><p class="text-xs text-muted">{{ __('open_source_stats.downloads') }}</p><p class="tabular text-2xl font-semibold">{{ $n($os['downloads']) }}</p>@if ($os['latest'])<p class="mt-1 text-xs text-muted">{{ __('open_source_stats.latest', ['version' => $os['latest']]) }}</p>@endif</div>
                <div class="{{ $tile }}"><p class="text-xs text-muted">{{ __('open_source_stats.clones') }}</p><p class="tabular text-2xl font-semibold">{{ $n($os['traffic']['clones'] ?? null) }}</p>@if ($os['traffic'])<p class="mt-1 text-xs text-muted">{{ __('open_source_stats.people_14d', ['count' => $n($os['traffic']['cloners_14d'])]) }}</p>@endif</div>
                <div class="{{ $tile }}"><p class="text-xs text-muted">{{ __('open_source_stats.views') }}</p><p class="tabular text-2xl font-semibold">{{ $n($os['traffic']['views'] ?? null) }}</p>@if ($os['traffic'])<p class="mt-1 text-xs text-muted">{{ __('open_source_stats.people_14d', ['count' => $n($os['traffic']['visitors_14d'])]) }}</p>@endif</div>
                <div class="{{ $tile }}"><p class="text-xs text-muted">{{ __('open_source_stats.stars') }}</p><p class="tabular text-2xl font-semibold">{{ $n($os['stars']) }}</p><p class="mt-1 text-xs text-muted">{{ __('open_source_stats.forks', ['count' => $n($os['forks'])]) }}</p></div>
            </div>
            <p class="mt-2 text-xs text-muted">
                @if ($os['traffic'] && $os['traffic']['since'])
                    {{ __('open_source_stats.since', ['date' => \App\Modules\Shared\Support\Format::date($os['traffic']['since'])]) }}
                @elseif (! $os['traffic'])
                    {{ __('open_source_stats.no_token') }}
                @endif
                {{ __('open_source_stats.privacy') }}
            </p>
        @endif
    </section>
@endif
