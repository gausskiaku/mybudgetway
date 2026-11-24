<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->user()?->theme === 'light' ? 'light' : 'dark' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('admin.title') }} · MyBudgetWay</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-bg font-sans text-fg antialiased">
<header class="border-b border-line bg-surface">
    <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-4 px-4 py-3">
        <span class="flex items-center gap-2 font-semibold"><x-icon name="shield" class="text-warning" /> {{ __('admin.title') }}</span>
        <nav class="flex flex-wrap gap-1 text-sm">
            @foreach (['admin.dashboard' => __('admin.nav.dashboard'), 'admin.users' => __('admin.nav.users'), 'admin.workspaces' => __('admin.nav.workspaces'), 'admin.security' => __('admin.nav.security')] as $r => $l)
                <a href="{{ route($r) }}" class="rounded-lg px-3 py-1.5 {{ request()->routeIs($r) ? 'bg-elevated text-fg' : 'text-muted hover:text-fg' }}">{{ $l }}</a>
            @endforeach
        </nav>
        <a href="{{ route('app') }}" class="ml-auto text-sm text-mint hover:underline">{{ __('admin.back_to_app') }}</a>
    </div>
</header>
<main class="mx-auto max-w-6xl px-4 py-6">
    <p class="mb-4 flex items-center gap-2 rounded-[12px] bg-elevated px-3 py-2 text-xs text-muted"><x-icon name="lock" class="size-4" /> {{ __('admin.privacy_notice') }}</p>
    @if (session('toast'))
        <p class="mb-4 rounded-[12px] bg-accent/15 px-3 py-2 text-sm text-accent" role="status">{{ session('toast') }}</p>
    @endif
    @yield('content')
</main>
@livewireScriptConfig
</body>
</html>
