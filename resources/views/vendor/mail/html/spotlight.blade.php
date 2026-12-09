@props(['title', 'meta' => null])
<table class="spotlight" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td style="padding: 16px;" width="48" valign="middle">
<table cellpadding="0" cellspacing="0" role="presentation"><tr><td class="spotlight-avatar" width="48" height="48" align="center" valign="middle">{{ mb_strtoupper(mb_substr(trim($title), 0, 1)) }}</td></tr></table>
</td>
<td style="padding: 16px 16px 16px 0;" valign="middle">
<p class="spotlight-title">{{ $title }}</p>
@if ($meta)
<p class="spotlight-meta">{{ $meta }}</p>
@endif
</td>
</tr>
</table>
