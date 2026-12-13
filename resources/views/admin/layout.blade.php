@php
    // Admin sections. Sidebar on computers; on phones the bottom bar shows four, the menu all.
    $adminGroups = [
        'watch' => [
            ['admin.dashboard', 'home', __('admin.nav.dashboard'), 'admin.dashboard'],
            ['admin.statistics', 'chart', __('admin.nav.statistics'), 'admin.statistics*'],
        ],
        'people' => [
            ['admin.users', 'users', __('admin.nav.users'), 'admin.users*'],
            ['admin.workspaces', 'wallet', __('admin.nav.workspaces'), 'admin.workspaces'],
            ['admin.messages', 'globe', __('admin.nav.messages'), 'admin.messages*'],
            ['admin.announcements', 'info', __('admin.nav.announcements'), 'admin.announcements*'],
        ],
        'site' => [
            ['admin.settings', 'settings', __('admin.nav.settings'), 'admin.settings*'],
            ['admin.texts', 'edit', __('admin.texts.title'), 'admin.texts*'],
            ['admin.system', 'tool', __('admin.nav.system'), 'admin.system*'],
            ['admin.versions', 'repeat', __('admin.versions.title'), 'admin.versions'],
        ],
        'security' => [
            ['admin.errors', 'alert', __('admin.errors_page.title'), 'admin.errors*'],
            ['admin.security', 'shield', __('admin.nav.security'), 'admin.security'],
            ['admin.audit', 'list', __('admin.nav.audit'), 'admin.audit'],
        ],
    ];
    $adminNav = array_merge(...array_values($adminGroups));
    $bottomNav = array_filter($adminNav, fn ($item) => in_array($item[0], ['admin.dashboard', 'admin.users', 'admin.statistics', 'admin.settings'], true));
@endphp
<!DOCTYPE html>
<html data-skin="classic" lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme === 'light' ? 'light' : 'dark' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0B0D0F">
    <meta name="robots" content="noindex">
    <title>{{ __('admin.title') }} · {{ brand_name() }}</title>
    @include('components.layouts.partials.head-brand')
    @include('offline.partials.meta')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-bg font-sans text-fg antialiased">
<div class="lg:flex">
{{-- Computer: sections in a sidebar, grouped --}}
<aside class="hidden shrink-0 flex-col border-r border-line bg-surface lg:sticky lg:top-0 lg:flex lg:h-dvh lg:w-64" aria-label="{{ __('admin.title') }}" data-testid="admin-sidebar">
    <p class="flex items-center gap-2 px-5 pb-2 pt-5 font-semibold"><x-icon name="shield" class="shrink-0 text-warning" /> {{ __('admin.short_title') }} <span class="truncate text-sm font-normal text-muted">{{ brand_name() }}</span></p>
    <nav class="min-h-0 flex-1 overflow-y-auto px-3 pb-4 text-sm" x-data x-init="$el.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest' })" aria-label="{{ __('admin.title') }}">
        @foreach ($adminGroups as $group => $items)
            <p class="px-3 pb-1 pt-4 text-xs font-medium text-muted">{{ __('admin.nav_groups.'.$group) }}</p>
            @foreach ($items as [$route, $icon, $label, $pattern])
                <a href="{{ route($route) }}" data-admin-side="{{ $route }}" @if (request()->routeIs($pattern)) aria-current="page" @endif
                   class="flex min-h-9 items-center gap-3 rounded-[12px] px-3 py-1.5 {{ request()->routeIs($pattern) ? 'bg-elevated font-medium text-fg' : 'text-muted hover:bg-elevated hover:text-fg' }}">
                    <x-icon :name="$icon" class="size-5 shrink-0 {{ request()->routeIs($pattern) ? 'text-accent' : '' }}" /> <span class="min-w-0">{{ $label }}</span>
                </a>
            @endforeach
        @endforeach
    </nav>
    <div class="space-y-1 border-t border-line px-3 py-3 text-sm">
        <a href="{{ route('app', ['space' => 1]) }}" class="flex min-h-10 items-center gap-3 rounded-[12px] px-3 py-2 text-mint hover:bg-elevated"><x-icon name="chevron-left" class="size-5 shrink-0" /> {{ __('admin.back_to_app') }}</a>
        <div class="flex items-center justify-between gap-2 px-3">
            <x-locale-switch />
            <form method="POST" action="{{ route('logout') }}">@csrf <button class="inline-flex size-10 items-center justify-center rounded-[12px] text-muted hover:bg-elevated hover:text-fg" aria-label="{{ __('auth.logout') }}" title="{{ __('auth.logout') }}"><x-icon name="logout" class="size-5" /></button></form>
        </div>
    </div>
</aside>
<div class="relative min-w-0 flex-1 overflow-x-clip">
    {{-- Sticky header (phone, tablet): Menu, title, back to the app --}}
    <header class="sticky top-0 z-30 border-b border-line bg-surface/95 backdrop-blur lg:hidden" data-testid="admin-header">
        <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
            <button type="button" class="-ml-1 inline-flex items-center gap-1.5 rounded-[12px] px-2 py-2 text-sm font-medium hover:bg-elevated"
                    x-data x-on:click="$dispatch('open-sheet', 'admin-menu')" aria-label="{{ __('nav.menu') }}" data-testid="admin-menu-button">
                <x-icon name="menu" /> <span>{{ __('nav.menu') }}</span>
            </button>
            <span class="flex items-center gap-2 font-semibold"><x-icon name="shield" class="text-warning" /> <span class="hidden sm:inline">{{ __('admin.title') }}</span><span class="sm:hidden">{{ __('admin.short_title') }}</span></span>
            <a href="{{ route('app', ['space' => 1]) }}" class="ml-auto inline-flex items-center gap-1 rounded-[12px] px-2 py-2 text-sm text-mint hover:bg-elevated">
                <x-icon name="chevron-left" class="size-4" /> <span class="hidden sm:inline">{{ __('admin.back_to_app') }}</span><span class="sm:hidden">{{ __('admin.app') }}</span>
            </a>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 pb-[calc(7rem+env(safe-area-inset-bottom))] pt-5 lg:px-8 lg:pb-10 lg:pt-8">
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
</div>

{{-- Fixed bottom bar (mobile): Overview, Users, Settings, System --}}
<nav class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface/95 backdrop-blur safe-bottom lg:hidden" aria-label="{{ __('admin.title') }}" data-testid="admin-bottom-nav">
    <div class="mx-auto grid max-w-md grid-cols-4">
        @foreach ($bottomNav as [$route, $icon, $label, $pattern])
            <a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif data-admin-bottom="{{ $route }}"
               class="flex min-h-14 flex-col items-center justify-center gap-0.5 text-xs text-center {{ request()->routeIs($pattern) ? 'text-accent' : 'text-muted' }}">
                <x-icon :name="$icon" class="size-5" /> {{ $label }}
            </a>
        @endforeach
    </div>
</nav>

<x-bottom-sheet name="admin-menu" :title="__('admin.title')">
    <nav aria-label="{{ __('admin.title') }}">
        @foreach ($adminGroups as $group => $items)
            <p class="pb-1 text-xs font-medium text-muted {{ $loop->first ? '' : 'pt-4' }}">{{ __('admin.nav_groups.'.$group) }}</p>
            <div class="grid grid-cols-2 gap-2">
                @foreach ($items as [$route, $icon, $label, $pattern])
                    <a href="{{ route($route) }}" data-admin-menu="{{ $route }}" @if (request()->routeIs($pattern)) aria-current="page" @endif
                       class="flex min-h-14 items-center gap-2 rounded-[12px] border border-line px-3 py-3 text-sm {{ request()->routeIs($pattern) ? 'bg-elevated text-fg' : 'text-muted hover:text-fg' }}">
                        <x-icon :name="$icon" class="size-5 shrink-0" /> <span class="min-w-0">{{ $label }}</span>
                    </a>
                @endforeach
            </div>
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
