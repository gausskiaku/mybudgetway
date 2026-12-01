@php
    // Admin sections. The bottom bar shows the first four, the menu all.
    $adminNav = [
        ['admin.dashboard', 'home', __('admin.nav.dashboard'), 'admin.dashboard'],
        ['admin.users', 'users', __('admin.nav.users'), 'admin.users*'],
        ['admin.statistics', 'chart', __('admin.nav.statistics'), 'admin.statistics*'],
        ['admin.settings', 'settings', __('admin.nav.settings'), 'admin.settings*'],
        ['admin.texts', 'edit', __('admin.texts.title'), 'admin.texts*'],
        ['admin.system', 'tool', __('admin.nav.system'), 'admin.system*'],
        ['admin.versions', 'repeat', __('admin.versions.title'), 'admin.versions'],
        ['admin.announcements', 'info', __('admin.nav.announcements'), 'admin.announcements*'],
        ['admin.messages', 'globe', __('admin.nav.messages'), 'admin.messages*'],
        ['admin.errors', 'alert', __('admin.errors_page.title'), 'admin.errors*'],
        ['admin.workspaces', 'wallet', __('admin.nav.workspaces'), 'admin.workspaces'],
        ['admin.security', 'shield', __('admin.nav.security'), 'admin.security'],
        ['admin.audit', 'list', __('admin.nav.audit'), 'admin.audit'],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme === 'light' ? 'light' : 'dark' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0B0D0F">
    <meta name="robots" content="noindex">
    <title>{{ __('admin.title') }} · {{ brand_name() }}</title>
    @include('components.layouts.partials.head-brand')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-bg font-sans text-fg antialiased">
<div class="relative min-w-0 overflow-x-clip">
    {{-- Sticky header: Menu (mobile), title, desktop nav, back to the app --}}
    <header class="sticky top-0 z-30 border-b border-line bg-surface/95 backdrop-blur" data-testid="admin-header">
        <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
            <button type="button" class="-ml-1 inline-flex items-center gap-1.5 rounded-[12px] px-2 py-2 text-sm font-medium hover:bg-elevated lg:hidden"
                    x-data x-on:click="$dispatch('open-sheet', 'admin-menu')" aria-label="{{ __('nav.menu') }}" data-testid="admin-menu-button">
                <x-icon name="menu" /> <span>{{ __('nav.menu') }}</span>
            </button>
            <span class="flex items-center gap-2 font-semibold"><x-icon name="shield" class="text-warning" /> <span class="hidden sm:inline">{{ __('admin.title') }}</span><span class="sm:hidden">{{ __('admin.short_title') }}</span></span>
            <nav class="hidden flex-wrap gap-1 text-sm lg:flex" aria-label="{{ __('admin.title') }}">
                @foreach ($adminNav as [$route, $icon, $label, $pattern])
                    <a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif
                       class="rounded-lg px-3 py-1.5 {{ request()->routeIs($pattern) ? 'bg-elevated text-fg' : 'text-muted hover:text-fg' }}">{{ $label }}</a>
                @endforeach
            </nav>
            <a href="{{ route('app', ['space' => 1]) }}" class="ml-auto inline-flex items-center gap-1 rounded-[12px] px-2 py-2 text-sm text-mint hover:bg-elevated">
                <x-icon name="chevron-left" class="size-4" /> <span class="hidden sm:inline">{{ __('admin.back_to_app') }}</span><span class="sm:hidden">{{ __('admin.app') }}</span>
            </a>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 pb-[calc(7rem+env(safe-area-inset-bottom))] pt-5 lg:pb-10">
        @include('components.layouts.partials.announcements')
        <p class="mb-4 flex items-start gap-2 rounded-[12px] bg-elevated px-3 py-2 text-xs text-muted"><x-icon name="lock" class="mt-0.5 size-4 shrink-0" /> {{ __('admin.privacy_notice') }}</p>
        @if (session('toast'))
            <p class="mb-4 rounded-[12px] bg-accent/15 px-3 py-2.5 text-sm text-accent" role="status" data-testid="admin-toast">{{ session('toast') }}</p>
        @endif
        @if ($errors->any())
            <div class="mb-4 rounded-[12px] bg-danger/15 px-3 py-2.5 text-sm text-danger" role="alert">
                <ul class="space-y-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>
</div>

{{-- Fixed bottom bar (mobile): Overview, Users, Settings, System --}}
<nav class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface/95 backdrop-blur safe-bottom lg:hidden" aria-label="{{ __('admin.title') }}" data-testid="admin-bottom-nav">
    <div class="mx-auto grid max-w-md grid-cols-4">
        @foreach (array_slice($adminNav, 0, 4) as [$route, $icon, $label, $pattern])
            <a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif data-admin-bottom="{{ $route }}"
               class="flex min-h-14 flex-col items-center justify-center gap-0.5 text-xs text-center {{ request()->routeIs($pattern) ? 'text-accent' : 'text-muted' }}">
                <x-icon :name="$icon" class="size-5" /> {{ $label }}
            </a>
        @endforeach
    </div>
</nav>

<x-bottom-sheet name="admin-menu" :title="__('admin.title')">
    <nav class="grid grid-cols-2 gap-2" aria-label="{{ __('admin.title') }}">
        @foreach ($adminNav as [$route, $icon, $label, $pattern])
            <a href="{{ route($route) }}" data-admin-menu="{{ $route }}"
               class="flex min-h-14 items-center gap-2 rounded-[12px] border border-line px-3 py-3 text-sm {{ request()->routeIs($pattern) ? 'bg-elevated text-fg' : 'text-muted hover:text-fg' }}">
                <x-icon :name="$icon" class="size-5" /> {{ $label }}
            </a>
        @endforeach
    </nav>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
        <x-locale-switch />
        <a href="{{ route('app', ['space' => 1]) }}" class="text-sm text-mint hover:underline">{{ __('admin.back_to_app') }}</a>
        <form method="POST" action="{{ route('logout') }}">@csrf <button class="inline-flex items-center gap-1 text-sm text-muted hover:text-fg"><x-icon name="logout" class="size-4" /> {{ __('auth.logout') }}</button></form>
    </div>
</x-bottom-sheet>
@livewireScriptConfig
<x-confirm-dialog />
</body>
</html>
