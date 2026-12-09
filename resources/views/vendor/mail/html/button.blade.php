@props([
    'url',
    'color' => 'primary',
    'align' => 'left',
])
<table class="action" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="button-cell" bgcolor="#1C8657">
<a href="{{ $url }}" class="button button-{{ $color }}" target="_blank" rel="noopener">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
