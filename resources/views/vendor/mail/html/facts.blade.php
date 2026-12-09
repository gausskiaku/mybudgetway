@props(['rows' => []])
@php($rows = array_filter($rows, fn ($v) => $v !== null && $v !== ''))
<table class="facts" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach ($rows as $label => $value)
<tr><td class="facts-label"@if ($loop->last) style="border-bottom: 0;"@endif>{{ $label }}</td><td class="facts-value"@if ($loop->last) style="border-bottom: 0;"@endif>{{ $value }}</td></tr>
@endforeach
</table>
