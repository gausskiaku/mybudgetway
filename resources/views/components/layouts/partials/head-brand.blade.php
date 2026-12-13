{{-- Branding from the platform settings: icons, app name, accent colour. --}}
<link rel="manifest" href="/manifest.webmanifest">
@if (settings('brand.icon'))
    <link rel="icon" href="{{ route('brand.asset', 'icon-192') }}" type="image/png" sizes="192x192">
    <link rel="apple-touch-icon" href="{{ route('brand.asset', 'apple') }}">
@else
    <link rel="icon" href="/icons/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
@endif
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ brand_name() }}">
@php($accent = settings('brand.accent'))
@if ($accent && ! in_array(strtoupper($accent), ['#39B982', '#1F5A44'], true) && preg_match('/^#[0-9a-fA-F]{6}$/', $accent))
    <style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">:root, :root[data-theme='light'] { --c-accent: {{ $accent }}; }</style>
@endif
