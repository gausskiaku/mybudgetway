<x-mail::message audience="admin" :preheader="$name.' · '.\Illuminate\Support\Str::limit($body, 90)">
<x-mail::title :eyebrow="__('mail.contact.eyebrow', [], $locale)">
{{ $subjectLine }}
</x-mail::title>

**{{ __('contact.mail_from', [], $locale) }}** {{ $name }} ([{{ $email }}](mailto:{{ $email }}))

<x-mail::panel>
{!! nl2br(e($body)) !!}
</x-mail::panel>

<x-mail::button :url="'mailto:'.$email.'?subject='.rawurlencode('Re: '.$subjectLine)">
{{ __('contact.reply', [], $locale) }}
</x-mail::button>

{{ __('contact.mail_reply', [], $locale) }}
</x-mail::message>
