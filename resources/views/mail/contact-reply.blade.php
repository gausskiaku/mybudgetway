<x-mail::message>
# {{ __('mail.greeting', ['name' => $name], $lang) }}

{!! nl2br(e($body)) !!}

{{ __('mail.salutation', [], $lang) }}

<x-mail::panel>
**{{ __('contact.your_message', [], $lang) }}**

{!! nl2br(e($question)) !!}
</x-mail::panel>
</x-mail::message>
