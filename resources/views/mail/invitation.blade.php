{{-- In the inviter's language, with one line in the other language for
     an invitee who does not read it. --}}
@php($other = app()->getLocale() === 'fr' ? 'en' : 'fr')
<x-mail::message :preheader="__('mail.invitation.preheader', ['name' => $inviterName, 'workspace' => $workspaceName])">
<x-mail::title :eyebrow="__('mail.invitation.eyebrow')">
{{ __('mail.invitation.heading', ['workspace' => $workspaceName]) }}
</x-mail::title>

{{ __('mail.invitation.intro', ['name' => $inviterName, 'workspace' => $workspaceName]) }}

<x-mail::spotlight :title="$workspaceName" :meta="__('mail.invitation.meta', ['name' => $inviterName, 'days' => $days])" />

<x-mail::button :url="$url">
{{ __('mail.invitation.action') }}
</x-mail::button>

{{ __('mail.invitation.ignore') }}

<x-mail::signature />

<x-slot:subcopy>
<p class="alt-lang">{{ __('mail.invitation.alt', ['name' => $inviterName, 'workspace' => $workspaceName], $other) }} <a href="{{ $url }}">{{ __('mail.invitation.action', [], $other) }} →</a></p>
<x-mail::fallback :url="$url" />
</x-slot:subcopy>
</x-mail::message>
