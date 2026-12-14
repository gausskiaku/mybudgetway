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
<html data-skin="app" lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme === 'dark' ? 'dark' : 'light' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ auth()->user()?->theme === 'dark' ? '#171512' : '#F6F7F6' }}">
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
    <div class="px-5 pb-3 pt-5">
        <x-brand />
        <p class="eyebrow mt-3 flex items-center gap-1.5"><x-icon name="shield" class="size-3.5 shrink-0 text-accent" /> {{ __('admin.title') }}</p>
    </div>
    <nav class="min-h-0 flex-1 overflow-y-auto px-3 pb-4 text-sm" x-data x-init="$el.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest' })" aria-label="{{ __('admin.title') }}">
        @foreach ($adminGroups as $group => $items)
            <p class="eyebrow px-3 pb-1.5 pt-5">{{ __('admin.nav_groups.'.$group) }}</p>
            @foreach ($items as [$route, $icon, $label, $pattern])
                <a href="{{ route($route) }}" data-admin-side="{{ $route }}" @if (request()->routeIs($pattern)) aria-current="page" @endif
                   class="relative flex min-h-9 items-center gap-3 rounded-lg px-3 py-1.5 {{ request()->routeIs($pattern) ? 'bg-card font-semibold text-ink shadow-paper before:absolute before:inset-y-2 before:-left-3 before:w-[3px] before:rounded-r before:bg-accent' : 'font-medium text-muted hover:bg-elevated/70 hover:text-fg' }}">
                    <x-icon :name="$icon" class="size-5 shrink-0 {{ request()->routeIs($pattern) ? 'text-accent' : '' }}" /> <span class="min-w-0">{{ $label }}</span>
                </a>
            @endforeach
        @endforeach
    </nav>
    <div class="space-y-1 border-t border-line px-3 py-3 text-sm">
        <a href="{{ route('app', ['space' => 1]) }}" class="flex min-h-10 items-center gap-3 rounded-lg px-3 py-2 font-medium text-accent hover:bg-elevated/70"><x-icon name="chevron-left" class="size-5 shrink-0" /> {{ __('admin.back_to_app') }}</a>
        <div class="flex items-center justify-between gap-2 px-3">
            <x-locale-switch />
            <form method="POST" action="{{ route('logout') }}">@csrf <button class="inline-flex size-10 items-center justify-center rounded-lg text-muted hover:bg-elevated hover:text-fg" aria-label="{{ __('auth.logout') }}" title="{{ __('auth.logout') }}"><x-icon name="logout" class="size-5" /></button></form>
        </div>
    </div>
</aside>
<div class="relative min-w-0 flex-1 overflow-x-clip">
    {{-- Sticky header (phone, tablet): Menu, title, back to the app --}}
    <header class="sticky top-0 z-30 border-b border-line bg-card/92 backdrop-blur lg:hidden" data-testid="admin-header">
        <div class="mx-auto flex max-w-6xl items-center gap-3 px-4 py-3">
            <button type="button" class="-ml-1 inline-flex items-center gap-1.5 rounded-full border border-line bg-card px-3 py-1.5 text-sm font-medium shadow-paper hover:border-line-strong"
                    x-data x-on:click="$dispatch('open-sheet', 'admin-menu')" aria-label="{{ __('nav.menu') }}" data-testid="admin-menu-button">
                <x-icon name="menu" /> <span>{{ __('nav.menu') }}</span>
            </button>
            <span class="flex items-center gap-2 font-semibold text-ink"><x-brand :wordmark="false" mark="size-6" /> <span class="hidden sm:inline">{{ __('admin.title') }}</span><span class="sm:hidden">{{ __('admin.short_title') }}</span></span>
            <a href="{{ route('app', ['space' => 1]) }}" class="ml-auto inline-flex items-center gap-1 rounded-lg px-2 py-2 text-sm font-medium text-accent hover:bg-elevated/70">
                <x-icon name="chevron-left" class="size-4" /> <span class="hidden sm:inline">{{ __('admin.back_to_app') }}</span><span class="sm:hidden">{{ __('admin.app') }}</span>
            </a>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 pb-[calc(7rem+env(safe-area-inset-bottom))] pt-5 lg:px-8 lg:pb-10 lg:pt-8">
        @include('components.layouts.partials.announcements')
        <p class="mb-6 flex items-start gap-2 text-xs leading-relaxed text-muted"><x-icon name="lock" class="mt-0.5 size-3.5 shrink-0 text-accent" /> {{ __('admin.privacy_notice') }}</p>
        @if (session('toast'))
            <p class="mb-4 flex items-center gap-2 rounded-lg border border-line bg-card px-4 py-3 text-sm font-medium text-ink shadow-paper" role="status" data-testid="admin-toast"><x-icon name="check" class="size-4 shrink-0 text-accent" />{{ session('toast') }}</p>
        @endif
        @if ($errors->any())
            <div class="mb-4 rounded-lg border border-danger/40 bg-danger/10 px-4 py-3 text-sm text-danger" role="alert">
                <ul class="space-y-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>
</div>
</div>

{{-- Fixed bottom bar (mobile): Overview, Users, Settings, System --}}
<nav class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-card/92 backdrop-blur safe-bottom lg:hidden" aria-label="{{ __('admin.title') }}" data-testid="admin-bottom-nav">
    <div class="mx-auto grid max-w-md grid-cols-4">
        @foreach ($bottomNav as [$route, $icon, $label, $pattern])
            <a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif data-admin-bottom="{{ $route }}"
               class="flex min-h-14 flex-col items-center justify-center gap-0.5 text-xs text-center {{ request()->routeIs($pattern) ? 'font-semibold text-accent' : 'text-muted' }}">
                <x-icon :name="$icon" class="size-5" /> {{ $label }}
            </a>
        @endforeach
    </div>
</nav>

<x-bottom-sheet name="admin-menu" :title="__('admin.title')">
    <nav aria-label="{{ __('admin.title') }}">
        @foreach ($adminGroups as $group => $items)
            <p class="eyebrow pb-1.5 {{ $loop->first ? '' : 'pt-4' }}">{{ __('admin.nav_groups.'.$group) }}</p>
            <div class="grid grid-cols-2 gap-2">
                @foreach ($items as [$route, $icon, $label, $pattern])
                    <a href="{{ route($route) }}" data-admin-menu="{{ $route }}" @if (request()->routeIs($pattern)) aria-current="page" @endif
                       class="flex min-h-14 items-center gap-2 rounded-lg border px-3 py-3 text-sm {{ request()->routeIs($pattern) ? 'border-accent/40 bg-card font-semibold text-ink shadow-paper' : 'border-line bg-surface text-muted hover:text-fg' }}">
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
