@props(['title' => null, 'description' => null])
@php
    $title = $title ?? __('landing.meta_title');
    $description = $description ?? __('landing.meta_description');
    $locale = app()->getLocale();
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" data-theme="dark" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0B0D0F">
    <link rel="canonical" href="{{ localized_url($locale) }}">
    @foreach (config('app.available_locales') as $alt)
        <link rel="alternate" hreflang="{{ $alt }}" href="{{ localized_url($alt) }}">
    @endforeach
    <link rel="alternate" hreflang="x-default" href="{{ localized_url(config('app.default_locale')) }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ brand_name() }}">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ localized_url($locale) }}">
    <meta property="og:image" content="{{ url('/og-image.png') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:locale" content="{{ $locale === 'fr' ? 'fr_CA' : 'en_CA' }}">
    <meta name="twitter:card" content="summary_large_image">
    @stack('head')
    @include('components.layouts.partials.head-brand')
    @include('offline.partials.meta')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-bg font-sans text-fg antialiased">
<a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-accent focus:px-3 focus:py-2 focus:text-accent-contrast">{{ __('nav.skip_to_content') }}</a>

<header class="sticky top-0 z-40 border-b border-line/60 bg-bg/90 backdrop-blur" x-data="{ open: false }">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
        <a href="{{ route('home') }}" class="flex items-center gap-2 font-semibold">
            <img src="{{ brand_icon_url() }}" alt="" width="28" height="28" class="size-7"> {{ brand_name() }}
        </a>
        <nav class="hidden items-center gap-6 text-sm text-muted md:flex" aria-label="{{ __('nav.main') }}">
            <a href="{{ route('home') }}#how" class="hover:text-fg">{{ __('landing.nav.how') }}</a>
            <a href="{{ route('home') }}#features" class="hover:text-fg">{{ __('landing.nav.features') }}</a>
            <a href="{{ route('home') }}#privacy" class="hover:text-fg">{{ __('landing.nav.privacy') }}</a>
            <a href="{{ route('home') }}#faq" class="hover:text-fg">{{ __('landing.nav.faq') }}</a>
            <a href="{{ route('home') }}#contact" class="hover:text-fg">{{ __('landing.nav.contact') }}</a>
            <a href="{{ route('guide') }}" class="hover:text-fg">{{ __('guide.short') }}</a>
        </nav>
        <div class="flex items-center gap-2">
            <x-locale-switch class="hidden sm:flex" />
            @guest
            <a href="{{ route('login') }}" class="hidden rounded-[12px] px-3 py-2 text-sm font-medium hover:bg-elevated sm:inline-flex">{{ __('landing.nav.login') }}</a>
            @if (settings('access.registration') === 'open')
                <a href="{{ route('register') }}" class="inline-flex rounded-[12px] bg-accent px-3 py-2 text-sm font-semibold text-accent-contrast hover:brightness-110">{{ __('landing.nav.cta') }}</a>
            @else
                <a href="{{ route('login') }}" class="inline-flex rounded-[12px] bg-accent px-3 py-2 text-sm font-semibold text-accent-contrast hover:brightness-110 sm:hidden">{{ __('landing.nav.login') }}</a>
            @endif
            @else
            <a href="{{ route('app') }}" class="inline-flex rounded-[12px] bg-accent px-3 py-2 text-sm font-semibold text-accent-contrast hover:brightness-110">{{ __('guide.back_app') }}</a>
            @endguest
            <button type="button" class="rounded-[12px] p-2 text-muted hover:bg-elevated md:hidden" x-on:click="open = !open" x-bind:aria-expanded="open" aria-controls="public-menu" aria-label="{{ __('landing.nav.menu') }}">
                <x-icon name="menu" />
            </button>
        </div>
    </div>
    <div id="public-menu" x-show="open" x-cloak class="border-t border-line px-4 pb-4 md:hidden">
        <nav class="flex flex-col py-2 text-sm" aria-label="{{ __('nav.main') }}">
            @foreach (['how', 'features', 'privacy', 'faq', 'contact'] as $anchor)
                <a href="{{ route('home') }}#{{ $anchor }}" x-on:click="open = false" class="rounded-[10px] px-2 py-2.5 hover:bg-elevated">{{ __('landing.nav.'.$anchor) }}</a>
            @endforeach
            <a href="{{ route('guide') }}" class="rounded-[10px] px-2 py-2.5 hover:bg-elevated">{{ __('guide.short') }}</a>
            @guest
            <a href="{{ route('login') }}" class="rounded-[10px] px-2 py-2.5 hover:bg-elevated">{{ __('landing.nav.login') }}</a>
            @endguest
        </nav>
        <x-locale-switch />
    </div>
</header>

<main id="main">
    @if (session('status'))
        <p class="mx-auto mt-4 max-w-3xl rounded-[12px] border border-accent/40 bg-accent/10 px-4 py-3 text-sm" role="status" data-testid="public-status">{{ session('status') }}</p>
    @endif
    {{ $slot }}
</main>

<footer class="border-t border-line/60">
    <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-8 text-sm text-muted sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <div class="flex items-center gap-2">
            <img src="{{ brand_icon_url() }}" alt="" width="20" height="20" class="size-5">
            <span>{{ brand_name() }} · {{ brand_tagline() }}</span>
        </div>
        <nav class="flex flex-wrap items-center gap-4" aria-label="{{ __('landing.footer.privacy') }}">
            <a href="{{ route('guide') }}" class="hover:text-fg">{{ __('guide.title') }}</a>
            <a href="{{ route('privacy') }}" class="hover:text-fg">{{ __('landing.footer.privacy') }}</a>
            <a href="{{ route('terms') }}" class="hover:text-fg">{{ __('landing.footer.terms') }}</a>
            <a href="{{ route('home') }}#contact" class="hover:text-fg" data-testid="footer-contact">{{ __('landing.nav.contact') }}</a>
            @if (settings('brand.support_email'))
                <a href="mailto:{{ settings('brand.support_email') }}" class="hover:text-fg">{{ __('landing.footer.contact') }}</a>
            @endif
            <x-locale-switch />
        </nav>
    </div>
    <p class="pb-8 text-center text-xs text-muted/80">{{ __('landing.footer.rights') }}</p>
</footer>
@livewireScriptConfig
</body>
</html>
