{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
@foreach ($pages as $page)
@foreach (config('app.available_locales') as $locale)
    <url>
        <loc>{{ localized_url($locale, $page) }}</loc>
@foreach (config('app.available_locales') as $alt)
        <xhtml:link rel="alternate" hreflang="{{ $alt }}" href="{{ localized_url($alt, $page) }}"/>
@endforeach
        <xhtml:link rel="alternate" hreflang="x-default" href="{{ localized_url(config('app.default_locale'), $page) }}"/>
    </url>
@endforeach
@endforeach
</urlset>
