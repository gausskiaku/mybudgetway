<x-mail::message>
# {{ __('admin.errors_page.mail_title', ['status' => $r->status ?: __('admin.errors_page.browser')]) }}

**{{ __('admin.errors_page.page') }}** {{ $r->path }}

**{{ __('admin.errors_page.kind') }}** {{ $r->kind }}

**{{ __('admin.errors_page.message') }}** {{ $r->message }}

@if ($r->place)
**{{ __('admin.errors_page.place') }}** {{ $r->place }}

@endif
{{ trans_choice('admin.errors_page.hits', $r->hits, ['count' => $r->hits]) }} · {{ $r->last_at->format('Y-m-d H:i') }}

<x-mail::button :url="route('admin.errors')">
{{ __('admin.errors_page.open') }}
</x-mail::button>
</x-mail::message>
