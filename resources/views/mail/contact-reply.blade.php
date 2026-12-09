<x-mail::message :preheader="__('mail.contact_reply.preheader', ['subject' => $subjectLine])">
<x-mail::title :eyebrow="__('mail.contact_reply.eyebrow')">
{{ __('mail.contact_reply.title') }}
</x-mail::title>

{{ __('mail.greeting', ['name' => $name]) }}

{!! nl2br(e($body)) !!}

<x-mail::signature />

<x-mail::panel>
**{{ __('contact.your_message') }}**

{!! nl2br(e($question)) !!}
</x-mail::panel>
</x-mail::message>
