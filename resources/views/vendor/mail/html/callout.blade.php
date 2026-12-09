@props(['tone' => 'info'])
<table class="callout" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="callout-cell callout-{{ $tone }}">{{ $slot }}</td>
</tr>
</table>
