@extends('admin.layout')
@php
    $scheduler = $health['scheduler'] ? \Carbon\CarbonImmutable::parse($health['scheduler']) : null;
    $inputClass = 'block w-full h-11 rounded-lg border border-line bg-surface px-3 text-fg focus:outline-none focus:ring-2 focus:ring-accent';
@endphp
@section('content')
    <h1 class="mb-4 text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.nav.system') }}</h1>

    <x-card :title="__('admin.health_title')" padding="p-0">
        <dl class="divide-y divide-line text-sm" data-testid="system-health">
            @foreach ([
                'php' => $health['php'],
                'laravel' => $health['laravel'],
                'database' => $health['database'] ? __('admin.ok') : __('admin.error'),
                'pending_jobs' => $health['pending_jobs'],
                'failed_jobs' => $health['failed_jobs'],
                'scheduler' => $scheduler ? $scheduler->diffForHumans() : __('admin_settings.system.never'),
                'disk' => $health['disk_free_gb'] !== null ? __('admin_settings.system.disk_value', ['free' => $health['disk_free_gb'], 'total' => $health['disk_total_gb']]) : '—',
                'mailer' => $health['mailer'],
                'environment' => $health['environment'].($health['debug'] ? ' · debug' : ''),
                'rates' => $health['rates'] === false ? __('admin_settings.system.rates_off') : ($health['rates'] ? \Carbon\CarbonImmutable::parse($health['rates'])->diffForHumans() : __('admin_settings.system.never')),
            ] as $key => $value)
                <div class="flex justify-between gap-4 px-4 py-2.5 sm:px-5">
                    <dt class="text-muted">{{ __('admin_settings.system.'.$key) }}</dt>
                    <dd class="tabular text-right font-medium {{ ($key === 'database' && ! $health['database']) || ($key === 'failed_jobs' && $value > 0) || ($key === 'scheduler' && (! $scheduler || $scheduler->lt(now()->subMinutes(10)))) ? 'text-warning' : '' }}">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </x-card>
    @if (! $scheduler || $scheduler->lt(now()->subMinutes(10)))
        {{-- The cron line is missing or stopped: say what no longer happens. --}}
        <div class="mt-3 rounded-lg border border-warning/40 bg-warning/10 p-4 text-sm" role="alert" data-testid="scheduler-warning">
            <p class="font-semibold text-warning">{{ __('admin_settings.system.scheduler_stale_title') }}</p>
            <p class="mt-1">{{ __('admin_settings.system.scheduler_stale_body') }}</p>
            <ul class="mt-2 list-disc space-y-0.5 pl-5 text-xs text-muted">
                <li>{{ __('admin_settings.system.scheduler_stale_autopay') }}</li>
                <li>{{ __('admin_settings.system.scheduler_stale_recurring') }}</li>
                <li>{{ __('admin_settings.system.scheduler_stale_mail') }}</li>
                <li>{{ __('admin_settings.system.scheduler_stale_rates') }}</li>
            </ul>
            <p class="mt-2 text-xs text-muted">{{ __('admin_settings.system.scheduler_help') }}</p>
            <code class="mt-2 block select-all break-all rounded bg-surface px-3 py-2 text-xs text-fg" data-testid="cron-line">{{ $cronLine }}</code>
        </div>
    @endif

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <x-card :title="__('admin_settings.system.tools')">
            <div class="grid gap-2">
                <form method="POST" action="{{ route('admin.settings.mail.test') }}">@csrf <x-button variant="secondary" icon="globe" class="w-full">{{ __('admin_settings.test_mail_send') }}</x-button></form>
                <form method="POST" action="{{ route('admin.system.caches') }}">@csrf <x-button variant="secondary" icon="repeat" class="w-full">{{ __('admin_settings.system.clear_caches') }}</x-button></form>
                @if ($health['rates'] !== false)
                    <form method="POST" action="{{ route('admin.system.rates') }}" data-testid="rates-refresh">@csrf <x-button variant="secondary" icon="globe" class="w-full">{{ __('admin_settings.system.rates_refresh') }}</x-button></form>
                @endif
                <x-button :href="route('admin.security')" variant="ghost" icon="shield" class="w-full">{{ __('admin.nav.security') }}</x-button>
                <x-button :href="route('admin.audit')" variant="ghost" icon="list" class="w-full">{{ __('admin.nav.audit') }}</x-button>
            </div>
        </x-card>

        <x-card :title="__('admin_settings.system.backup')" :subtitle="__('admin_settings.system.backup_help')">
            @if (auth()->user()->two_factor_confirmed_at)
                <form method="POST" action="{{ route('admin.system.backup') }}" class="space-y-3" data-testid="backup-form" data-download>
                    @csrf
                    <fieldset class="space-y-2">
                        <legend class="mb-1 text-sm font-medium">{{ __('admin_settings.system.backup_contents') }}</legend>
                        @foreach (['site', 'database'] as $kind)
                            <label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-lg border border-line px-3 py-2.5 text-sm">
                                <input type="radio" name="contents" value="{{ $kind }}" class="mt-0.5 size-4 shrink-0 accent-accent" @checked(old('contents', 'site') === $kind)>
                                <span><span class="font-medium">{{ __('admin_settings.system.backup_'.$kind) }}</span><span class="block text-xs text-muted">{{ __('admin_settings.system.backup_'.$kind.'_help') }}</span></span>
                            </label>
                        @endforeach
                    </fieldset>
                    <div class="space-y-1.5">
                        <label for="bk_password" class="block text-sm font-medium">{{ __('admin_settings.system.your_password') }}</label>
                        <input id="bk_password" type="password" name="password" required autocomplete="current-password" class="{{ $inputClass }}">
                    </div>
                    <div class="space-y-1.5">
                        <label for="bk_archive" class="block text-sm font-medium">{{ __('admin_settings.system.archive_password') }}</label>
                        <input id="bk_archive" type="password" name="archive_password" required minlength="12" autocomplete="new-password" class="{{ $inputClass }}">
                    </div>
                    <div class="space-y-1.5">
                        <label for="bk_archive2" class="block text-sm font-medium">{{ __('admin_settings.system.archive_password_confirm') }}</label>
                        <input id="bk_archive2" type="password" name="archive_password_confirmation" required minlength="12" autocomplete="new-password" class="{{ $inputClass }}">
                    </div>
                    <x-button icon="download" class="w-full">{{ __('admin_settings.system.download_backup') }}</x-button>
                </form>
                <p class="mt-3 text-xs text-muted">{{ __('admin_settings.system.backup_wait') }}</p>
            @else
                <p class="flex items-start gap-2 rounded-lg bg-warning/15 px-3 py-2.5 text-sm text-warning"><x-icon name="lock" class="mt-0.5 size-4 shrink-0" /> {{ __('admin_settings.errors.backup_2fa') }}</p>
                <x-button :href="route('settings')" variant="secondary" icon="lock" class="mt-3 w-full">{{ __('admin_settings.system.enable_2fa') }}</x-button>
            @endif
            <p class="mt-3 text-xs text-muted" data-testid="last-backup">{{ __('admin_settings.system.last_backup') }} : {{ $health['last_backup'] ? \Carbon\CarbonImmutable::parse($health['last_backup'])->diffForHumans() : __('admin_settings.system.never') }}</p>
        </x-card>
    </div>
@endsection
