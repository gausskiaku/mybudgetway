@props(['eyebrow' => null, 'tone' => null])
@if ($eyebrow)
<p class="eyebrow{{ $tone ? ' eyebrow-'.$tone : '' }}">{{ $eyebrow }}</p>
@endif
<h1>{{ $slot }}</h1>
