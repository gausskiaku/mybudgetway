<x-mail::message :preheader="__('admin_settings.test_mail_body', ['app' => brand_name()])">
<x-mail::title :eyebrow="__('mail.test.eyebrow')">
{{ __('mail.test.title') }}
</x-mail::title>

{{ __('admin_settings.test_mail_body', ['app' => brand_name()]) }}

<x-mail::button :url="config('app.url')">
{{ __('mail.open_app') }}
</x-mail::button>

<x-mail::signature />
</x-mail::message>
