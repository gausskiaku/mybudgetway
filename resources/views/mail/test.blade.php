<x-mail::message>
# {{ __('admin_settings.test_mail_subject', ['app' => brand_name()]) }}

{{ __('admin_settings.test_mail_body', ['app' => brand_name()]) }}

<x-mail::button :url="config('app.url')">
{{ __('mail.open_app') }}
</x-mail::button>
</x-mail::message>
