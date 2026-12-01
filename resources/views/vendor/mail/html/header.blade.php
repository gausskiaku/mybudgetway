@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
<img src="{{ brand_mail_logo_url() }}" width="44" height="44" alt="" style="width: 44px; height: 44px; border-radius: 10px; vertical-align: middle;">
<span style="vertical-align: middle; padding-left: 10px;">{!! $slot !!}</span>
</a>
</td>
</tr>
