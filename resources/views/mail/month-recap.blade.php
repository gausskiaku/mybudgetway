{{-- Month-end recap: the month's statement like a bank statement, the
     gap with the plan, categories over budget, who pays whom; the details
     are in the attached PDF. --}}
@php
    use App\Modules\Shared\Support\Format;
    $cur = $recap['currency'];
@endphp
<x-mail::message :preheader="$preheader">
<x-mail::title :eyebrow="$eyebrow" :tone="$tone === 'warning' ? 'warning' : null">
{{ $title }}
</x-mail::title>

{{ __('mail.greeting', ['name' => $name]) }}

{{ $intro }}

<x-mail::facts :rows="$lines" />

<x-mail::callout :tone="$tone">
{{ $summary }}
</x-mail::callout>

@if ($recap['over']->isNotEmpty())
**{{ __('recap.mail.over_title') }}**

@foreach ($recap['over']->take(5) as $c)
- {{ $c->status === 'unplanned'
    ? __('recap.mail.over_unplanned', ['category' => $c->label, 'actual' => Format::money($c->actual, $cur)])
    : __('recap.mail.over_line', ['category' => $c->label, 'actual' => Format::money($c->actual, $cur), 'planned' => Format::money($c->planned, $cur)]) }}
@endforeach

@endif
@if ($recap['settlement'])
**{{ __('recap.mail.settlement_title') }}**

@foreach ($recap['settlement']['lines'] as $line)
{{ $line }}

@endforeach
@endif
<x-mail::button :url="$url">
{{ __('recap.mail.action') }}
</x-mail::button>

@if ($withPdf)
{{ __('recap.mail.pdf_note') }}
@else
{{ __('recap.mail.pdf_note_off') }}@if ($pdfUrl) [{{ __('recap.mail.pdf_link') }}]({{ $pdfUrl }})@endif

@endif

<x-mail::signature />

<x-slot:subcopy>
<p>{{ __('recap.mail.turn_off') }}</p>
<x-mail::fallback :url="$url" />
</x-slot:subcopy>
</x-mail::message>
