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
    <meta name="theme-color" content="#171512">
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

<header class="sticky top-0 z-40 border-b border-transparent bg-bg/85 backdrop-blur-md transition-colors" x-data="{ open: false, scrolled: false }"
        x-init="scrolled = window.scrollY > 8" x-on:scroll.window="scrolled = window.scrollY > 8" x-bind:class="scrolled ? '!border-line' : ''">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-5 py-4 sm:px-6">
        <a href="{{ route('home') }}" aria-label="{{ brand_name() }}">
            <x-brand />
        </a>
        <nav class="hidden items-center gap-6 whitespace-nowrap text-[15px] text-muted lg:flex" aria-label="{{ __('nav.main') }}">
            <a href="{{ route('home') }}#how" class="link-draw hover:text-ink">{{ __('landing.nav.how') }}</a>
            <a href="{{ route('home') }}#features" class="link-draw hover:text-ink">{{ __('landing.nav.features') }}</a>
            <a href="{{ route('home') }}#privacy" class="link-draw hover:text-ink">{{ __('landing.nav.privacy') }}</a>
            <a href="{{ route('home') }}#faq" class="link-draw hover:text-ink">{{ __('landing.nav.faq') }}</a>
            <a href="{{ route('home') }}#contact" class="link-draw hover:text-ink">{{ __('landing.nav.contact') }}</a>
            <a href="{{ route('guide') }}" class="link-draw hidden hover:text-ink xl:inline">{{ __('guide.short') }}</a>
        </nav>
        <div class="flex items-center gap-2">
            <x-locale-switch class="hidden xl:flex" />
            @guest
            <a href="{{ route('login') }}" class="hidden whitespace-nowrap rounded-lg px-3 py-2 text-[15px] font-medium hover:bg-elevated sm:inline-flex">{{ __('landing.nav.login') }}</a>
            @if (settings('access.registration') === 'open')
                <a href="{{ route('register') }}" class="inline-flex rounded-lg bg-accent px-4 py-2 text-[15px] font-semibold text-accent-contrast transition hover:-translate-y-px hover:brightness-[1.08]">{{ __('landing.nav.cta') }}</a>
            @else
                <a href="{{ route('login') }}" class="inline-flex rounded-lg bg-accent px-4 py-2 text-[15px] font-semibold text-accent-contrast hover:brightness-[1.08] sm:hidden">{{ __('landing.nav.login') }}</a>
            @endif
            @else
            <a href="{{ route('app') }}" class="inline-flex rounded-lg bg-accent px-4 py-2 text-[15px] font-semibold text-accent-contrast hover:brightness-[1.08]">{{ __('guide.back_app') }}</a>
            @endguest
            <button type="button" class="flex size-11 items-center justify-center rounded-lg text-fg hover:bg-elevated lg:hidden" x-on:click="open = !open" x-bind:aria-expanded="open" aria-controls="public-menu" aria-label="{{ __('landing.nav.menu') }}">
                <x-icon name="menu" />
            </button>
        </div>
    </div>
    <div id="public-menu" x-show="open" x-cloak x-transition.origin.top.duration.150ms class="border-t border-line bg-bg px-5 pb-5 lg:hidden">
        <nav class="flex flex-col py-2 text-base" aria-label="{{ __('nav.main') }}">
            @foreach (['how', 'features', 'privacy', 'faq', 'contact'] as $anchor)
                <a href="{{ route('home') }}#{{ $anchor }}" x-on:click="open = false" class="border-b border-line py-3.5 font-medium">{{ __('landing.nav.'.$anchor) }}</a>
            @endforeach
            <a href="{{ route('guide') }}" class="border-b border-line py-3.5 font-medium">{{ __('guide.short') }}</a>
            @guest
            <a href="{{ route('login') }}" class="py-3.5 font-medium">{{ __('landing.nav.login') }}</a>
            @endguest
        </nav>
        <x-locale-switch />
    </div>
</header>

<main id="main">
    @if (session('status'))
        <p class="mx-auto mt-4 max-w-3xl rounded-lg border border-accent/30 bg-accent/10 px-4 py-3 text-sm" role="status" data-testid="public-status">{{ session('status') }}</p>
    @endif
    {{ $slot }}
</main>

<footer class="border-t border-line bg-surface">
    <div class="mx-auto grid max-w-6xl gap-10 px-5 py-14 text-sm text-muted sm:px-6 md:grid-cols-[1.4fr_1fr]">
        <div>
            <x-brand />
            <p class="mt-4 max-w-xs font-display text-base text-fg/80">{{ brand_tagline() }}</p>
            <p class="mt-6 text-xs">{{ __('landing.footer.rights') }}</p>
        </div>
        <nav class="flex flex-col gap-3 md:items-end" aria-label="{{ __('landing.footer.privacy') }}">
            <a href="{{ route('guide') }}" class="link-draw w-fit hover:text-ink">{{ __('guide.title') }}</a>
            <a href="{{ route('privacy') }}" class="link-draw w-fit hover:text-ink">{{ __('landing.footer.privacy') }}</a>
            <a href="{{ route('terms') }}" class="link-draw w-fit hover:text-ink">{{ __('landing.footer.terms') }}</a>
            @if (config('app.repository_url'))
                <a href="{{ config('app.repository_url') }}" class="link-draw w-fit hover:text-ink" rel="noopener" data-testid="footer-source">{{ __('landing.footer.source') }}</a>
            @endif
            <a href="{{ route('home') }}#contact" class="link-draw w-fit hover:text-ink" data-testid="footer-contact">{{ __('landing.nav.contact') }}</a>
            @if (settings('brand.support_email'))
                <a href="mailto:{{ settings('brand.support_email') }}" class="link-draw w-fit hover:text-ink">{{ __('landing.footer.contact') }}</a>
            @endif
            <x-locale-switch class="mt-2" />
        </nav>
    </div>
</footer>
@livewireScriptConfig
</body>
</html>
