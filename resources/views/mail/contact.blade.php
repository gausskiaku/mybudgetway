<x-mail::message>
# {{ $subjectLine }}

**{{ __('contact.mail_from', [], $locale) }}** {{ $name }} ({{ $email }})

<x-mail::panel>
{!! nl2br(e($body)) !!}
</x-mail::panel>

{{ __('contact.mail_reply', [], $locale) }}
</x-mail::message>
