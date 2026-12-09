@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" class="brand" style="display: inline-block; text-decoration: none;"><img src="{{ brand_mail_logo_url() }}" width="36" height="36" alt="" class="brand-logo"><span class="brand-name">{!! $slot !!}</span></a>
</td>
</tr>
