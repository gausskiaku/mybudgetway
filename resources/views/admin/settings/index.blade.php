@extends('admin.layout')
@php($icons = ['branding' => 'sparkle', 'mail' => 'globe', 'google' => 'lock', 'alerts' => 'alert', 'maintenance' => 'tool', 'access' => 'lock', 'localization' => 'globe', 'features' => 'settings', 'legal' => 'book', 'landing' => 'home'])
@section('content')
    <h1 class="mb-1 text-[1.75rem] font-semibold leading-tight tracking-tight text-ink sm:text-[2rem]">{{ __('admin.nav.settings') }}</h1>
    <p class="mb-4 text-sm text-muted">{{ __('admin_settings.intro') }}</p>
    <ul class="grid gap-2 sm:grid-cols-2" data-testid="settings-sections">
        @foreach ($sections as $section)
            <li>
                <a href="{{ route('admin.settings.edit', $section) }}" class="flex min-h-16 items-center gap-3 rounded-xl border border-line/60 bg-card px-4 py-3 hover:bg-elevated">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-accent/15 text-accent"><x-icon :name="$icons[$section] ?? 'settings'" class="size-5" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium">{{ __('admin_settings.sections.'.$section.'.title') }}</span>
                        <span class="block text-sm text-muted">{{ __('admin_settings.sections.'.$section.'.text') }}</span>
                    </span>
                    <x-icon name="chevron-right" class="size-4 text-muted" />
                </a>
            </li>
        @endforeach
        <li>
            <a href="{{ route('admin.announcements') }}" class="flex min-h-16 items-center gap-3 rounded-xl border border-line/60 bg-card px-4 py-3 hover:bg-elevated">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-accent/15 text-accent"><x-icon name="info" class="size-5" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block font-medium">{{ __('admin.nav.announcements') }}</span>
                    <span class="block text-sm text-muted">{{ __('admin_settings.sections.announcements.text') }}</span>
                </span>
                <x-icon name="chevron-right" class="size-4 text-muted" />
            </a>
        </li>
    </ul>
@endsection
