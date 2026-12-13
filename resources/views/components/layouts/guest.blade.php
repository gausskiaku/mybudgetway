@props(['title' => null, 'offline' => false, 'wide' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#F4EFE6">
    <meta name="robots" content="noindex, follow">
    <title>{{ $title ? $title.' · ' : '' }}{{ brand_name() }}</title>
    @include('components.layouts.partials.head-brand')
    @include('offline.partials.meta', ['offlinePage' => $offline])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-bg font-sans text-fg antialiased">
<div class="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,0.85fr)]">
    <div class="flex min-h-dvh flex-col">
        <header class="flex items-center justify-between px-5 py-5 sm:px-10">
            <a href="{{ route('home') }}" aria-label="{{ brand_name() }}"><x-brand /></a>
            <x-locale-switch />
        </header>
        <main id="main" class="flex flex-1 items-start justify-center px-5 pb-12 pt-6 sm:items-center sm:pt-0">
            <div class="w-full {{ $wide ? 'max-w-2xl' : 'max-w-[26rem]' }}">
                {{ $slot }}
            </div>
        </main>
        <footer class="px-5 pb-6 text-center text-xs text-muted sm:px-10 lg:text-left">{{ brand_tagline() }}</footer>
    </div>

    {{-- A quiet companion panel on large screens: a note from the notebook, not a sales pitch. --}}
    <aside class="relative hidden overflow-hidden bg-accent text-accent-contrast lg:flex lg:flex-col lg:justify-between lg:p-14" aria-hidden="true">
        <svg class="absolute -right-32 -top-44 h-[480px] w-[480px] opacity-[0.10]" viewBox="0 0 64 64" fill="none">
            <path d="M15 47.5c9.5 0 9-13 17.5-13S41 22 49 22" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/>
            <circle cx="49" cy="22" r="7" stroke="currentColor" stroke-width="1.2"/>
        </svg>
        <p class="eyebrow !text-accent-contrast/70">{{ __('auth.aside.eyebrow') }}</p>
        <figure class="relative max-w-md">
            <blockquote class="font-display text-[2.1rem] font-medium leading-[1.15] tracking-tight">
                {{ __('auth.aside.quote') }}
            </blockquote>
            <figcaption class="mt-6 max-w-sm text-[15px] leading-relaxed text-accent-contrast/75">{{ __('auth.aside.note') }}</figcaption>
        </figure>
        <ul class="relative space-y-2.5 text-sm text-accent-contrast/80">
            @foreach (['one', 'two', 'three'] as $k)
                <li class="flex items-center gap-3"><span class="size-1.5 rounded-full bg-marker"></span>{{ __('auth.aside.'.$k) }}</li>
            @endforeach
        </ul>
    </aside>
</div>
@livewireScriptConfig
</body>
</html>
