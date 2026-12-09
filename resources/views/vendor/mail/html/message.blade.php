@props(['preheader' => null, 'audience' => 'user'])
<x-mail::layout :preheader="$preheader">
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ brand_name() }}
</x-mail::header>
</x-slot:header>

{!! $slot !!}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<x-mail::footer>
**{{ brand_name() }}** · {{ brand_tagline() }}

{{ $audience === 'admin' ? __('mail.footer_admin') : localized_setting('mail.footer', __('mail.footer')) }}
@if (settings('brand.support_email'))

{{ __('mail.footer_support') }} [{{ settings('brand.support_email') }}](mailto:{{ settings('brand.support_email') }})
@endif

© {{ date('Y') }} {{ brand_name() }} · [{{ parse_url((string) config('app.url'), PHP_URL_HOST) }}]({{ config('app.url') }})
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
