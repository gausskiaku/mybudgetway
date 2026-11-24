{{-- Shown (HTTP 503) while the admin has switched maintenance mode on. --}}
@php($ends = settings('maintenance.ends_at'))
<x-layouts.guest :title="__('admin_settings.maintenance_title')">
    <div class="rounded-[16px] border border-line bg-card p-6 text-center" data-testid="maintenance-page">
        <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-warning/15 text-warning"><x-icon name="tool" /></span>
        <h1 class="mt-4 text-xl font-semibold">{{ __('admin_settings.maintenance_title') }}</h1>
        <p class="mt-2 whitespace-pre-line text-muted">{{ localized_setting('maintenance.message', __('admin_settings.maintenance_default')) }}</p>
        @if ($ends)
            <p class="mt-3 text-sm text-muted">{{ __('admin_settings.maintenance_until', ['date' => \App\Modules\Shared\Support\Format::date(\Carbon\CarbonImmutable::parse($ends)).' '.\Carbon\CarbonImmutable::parse($ends)->format('H:i')]) }}</p>
        @endif
        @guest
            <p class="mt-5 text-xs text-muted"><a href="{{ route('login') }}" class="text-mint hover:underline">{{ __('admin_settings.maintenance_admin_login') }}</a></p>
        @endguest
    </div>
</x-layouts.guest>
