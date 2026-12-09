{{-- Layout of every notification (account, security, household): an
     action-first title, the greeting, the text, one button and a note. --}}
<x-mail::message :preheader="$preheader ?? null">
<x-mail::title :eyebrow="$eyebrow ?? null" :tone="$tone ?? null">
{{ $title }}
</x-mail::title>

@if (! empty($greeting))
{{ $greeting }}

@endif
@foreach ($introLines as $line)
{{ $line }}

@endforeach
@isset($actionText)
<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>
@endisset
@if (! empty($note))
<x-mail::callout :tone="$tone ?? 'info'">
{{ $note }}
</x-mail::callout>

@endif
@foreach ($outroLines as $line)
{{ $line }}

@endforeach
<x-mail::signature />
@isset($actionText)
<x-slot:subcopy>
<x-mail::fallback :url="$actionUrl" />
</x-slot:subcopy>
@endisset
</x-mail::message>
