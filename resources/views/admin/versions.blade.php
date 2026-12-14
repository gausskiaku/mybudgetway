@extends('admin.layout')
@php
    // Stored in UTC, shown in the admin's own time.
    $when = function (string $at) {
        $local = \Carbon\CarbonImmutable::parse($at)->setTimezone(auth()->user()->timezone ?: config('app.timezone'));

        return \App\Modules\Shared\Support\Format::date($local).' '.$local->format('H:i');
    };
    $last = $deployments->first();
    $locale = app()->getLocale() === 'en' ? 'en' : 'fr';
@endphp
@section('content')
    <h1 class="mb-1 text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.versions.title') }}</h1>
    <p class="mb-4 text-sm text-muted">{{ __('admin.versions.help') }}</p>

    <x-card :title="__('admin.versions.live')" padding="p-0">
        <dl class="divide-y divide-line text-sm" data-testid="version-live">
            <div class="flex items-center justify-between gap-4 px-4 py-3 sm:px-5">
                <dt class="text-muted">{{ __('admin.versions.number') }}</dt>
                <dd class="tabular text-xl font-semibold">{{ $current }}</dd>
            </div>
            <div class="flex items-center justify-between gap-4 px-4 py-2.5 sm:px-5">
                <dt class="text-muted">{{ __('admin.versions.commit') }}</dt>
                <dd class="text-right font-mono">@if ($commit)<a href="{{ $repository }}/commit/{{ $commit }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center text-mint hover:underline">{{ substr($commit, 0, 7) }}</a>@else {{ __('admin.versions.local') }} @endif</dd>
            </div>
            <div class="flex items-center justify-between gap-4 px-4 py-2.5 sm:px-5">
                <dt class="text-muted">{{ __('admin.versions.database') }}</dt>
                <dd class="text-right font-medium {{ $pending ? 'text-warning' : 'text-accent' }}" data-testid="version-database">{{ $pending ? trans_choice('admin.versions.pending', $pending, ['count' => $pending]) : __('admin.versions.up_to_date') }}</dd>
            </div>
            <div class="flex items-center justify-between gap-4 px-4 py-2.5 sm:px-5">
                <dt class="text-muted">{{ __('admin.versions.last') }}</dt>
                <dd class="text-right font-medium {{ $last && ! $last->ok ? 'text-danger' : '' }}">{{ $last ? ($last->ok ? __('admin.versions.ok') : __('admin.versions.failed')).' · '.$when($last->deployed_at) : __('admin.versions.none_yet') }}</dd>
            </div>
        </dl>
    </x-card>

    <x-card :title="__('admin.versions.releases')" class="mt-4">
        <ol class="space-y-4" data-testid="version-releases">
            @foreach ($releases as $release)
                <li>
                    <p class="flex flex-wrap items-baseline justify-between gap-x-3">
                        <span class="font-semibold tabular">{{ $release['version'] }} @if ($release['version'] === $current)<span class="ml-1 rounded-full bg-accent/15 px-2 py-0.5 text-xs font-medium text-accent">{{ __('admin.versions.online') }}</span>@endif</span>
                        <span class="tabular text-xs text-muted">{{ strlen($release['date']) > 10 ? $when($release['date']) : \App\Modules\Shared\Support\Format::date(\Carbon\CarbonImmutable::parse($release['date'])) }}</span>
                    </p>
                    <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm text-muted">@foreach ($release[$locale] as $note)<li>{{ $note }}</li>@endforeach</ul>
                </li>
            @endforeach
        </ol>
    </x-card>

    <x-card :title="__('admin.versions.history')" :subtitle="__('admin.versions.history_help')" class="mt-4">
        <ul class="space-y-2" data-testid="version-history">
            @forelse ($deployments as $d)
                <li class="rounded-lg border border-line px-3 py-2.5 text-sm">
                    <p class="flex flex-wrap items-baseline justify-between gap-x-3">
                        <span class="font-medium tabular">{{ $d->version }} @if ($d->commit)<span class="font-mono text-xs text-muted">{{ substr($d->commit, 0, 7) }}</span>@endif</span>
                        <span class="tabular text-xs text-muted">{{ $when($d->deployed_at) }}</span>
                    </p>
                    <p class="mt-0.5 text-xs">
                        <span class="{{ $d->ok ? 'text-accent' : 'text-danger' }}">{{ $d->ok ? __('admin.versions.ok') : __('admin.versions.failed_at', ['step' => $d->failed_step ?? '?']) }}</span>
                        · <span class="{{ $d->backup_ok ? 'text-muted' : 'text-warning' }}">{{ $d->backup_ok ? __('admin.versions.backup_ok') : __('admin.versions.backup_failed') }}</span>
                        · <span class="text-muted">{{ trans_choice('admin.versions.migrations', $d->migrations, ['count' => $d->migrations]) }}</span>
                    </p>
                </li>
            @empty
                <li class="text-sm text-muted">{{ __('admin.versions.none_yet_help') }}</li>
            @endforelse
        </ul>
        <x-button :href="$repository.'/actions/workflows/production.yml'" target="_blank" rel="noopener noreferrer" variant="secondary" icon="globe" class="mt-4 w-full">{{ __('admin.versions.github') }}</x-button>
    </x-card>

    <x-card :title="__('admin.versions.rollback')" class="mt-4">
        <p class="text-sm text-muted">{{ __('admin.versions.rollback_help') }}</p>
    </x-card>
@endsection
