<x-mail::message>
# {{ __('mail.invitation.heading', ['workspace' => $workspaceName], 'fr') }}

{{ __('mail.invitation.intro', ['name' => $inviterName, 'workspace' => $workspaceName], 'fr') }}

{{ __('mail.invitation.expires', ['days' => $days], 'fr') }}

---

# {{ __('mail.invitation.heading', ['workspace' => $workspaceName], 'en') }}

{{ __('mail.invitation.intro', ['name' => $inviterName, 'workspace' => $workspaceName], 'en') }}

{{ __('mail.invitation.expires', ['days' => $days], 'en') }}

<x-mail::button :url="$url">
{{ __('mail.invitation.action', [], 'fr') }} / {{ __('mail.invitation.action', [], 'en') }}
</x-mail::button>

{{ __('mail.invitation.ignore', [], 'fr') }}<br>
{{ __('mail.invitation.ignore', [], 'en') }}

{{ brand_name() }}
</x-mail::message>
