@php($status = $r->status ?: __('admin.errors_page.browser'))
<x-mail::message audience="admin" :preheader="$r->path.' · '.$r->message">
<x-mail::title :eyebrow="__('mail.error.eyebrow')" tone="danger">
{{ __('admin.errors_page.mail_title', ['status' => $status]) }}
</x-mail::title>

<x-mail::facts :rows="[
    __('admin.errors_page.page') => $r->path,
    __('admin.errors_page.kind') => $r->kind,
    __('admin.errors_page.message') => $r->message,
    __('admin.errors_page.place') => $r->place,
    __('mail.error.seen') => trans_choice('admin.errors_page.hits', $r->hits, ['count' => $r->hits]).' · '.$r->last_at->format('Y-m-d H:i'),
]" />

<x-mail::button :url="route('admin.errors')">
{{ __('admin.errors_page.open') }}
</x-mail::button>
</x-mail::message>
