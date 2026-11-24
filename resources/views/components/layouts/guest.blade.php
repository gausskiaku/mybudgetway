@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0B0D0F">
    <title>{{ $title ? $title.' · ' : '' }}MyBudgetWay</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/icons/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-bg font-sans text-fg antialiased">
<div class="flex min-h-dvh flex-col">
    <header class="flex items-center justify-between px-5 py-4 sm:px-8">
        <a href="{{ route('home') }}" class="flex items-center gap-2 font-semibold">
            <img src="/icons/icon.svg" alt="" class="size-7"> MyBudgetWay
        </a>
        <x-locale-switch />
    </header>
    <main id="main" class="flex flex-1 items-start justify-center px-5 pb-12 pt-4 sm:items-center sm:pt-0">
        <div class="w-full max-w-md">
            {{ $slot }}
        </div>
    </main>
    <footer class="px-5 pb-6 text-center text-xs text-muted">{{ __('common.tagline') }}</footer>
</div>
@livewireScriptConfig
</body>
</html>
