@props(['tiles' => [], 'chips' => [], 'bars' => [], 'barsTitle' => null, 'note' => null])
@php
    // Email-safe "mini dashboard": tables and inline colours only (Gmail,
    // Outlook, Apple Mail). No blank line inside: Markdown would cut the HTML.
    $tones = [
        'good' => ['fg' => '#1C8657', 'bg' => '#EEF7F2', 'bar' => '#39B982'],
        'warn' => ['fg' => '#9A6400', 'bg' => '#FFF6E5', 'bar' => '#E8B04A'],
        'bad' => ['fg' => '#C3322A', 'bg' => '#FDECEA', 'bar' => '#E5534B'],
        'neutral' => ['fg' => '#111417', 'bg' => '#F6F8F7', 'bar' => '#8C969E'],
    ];
    $t = fn ($tone) => $tones[$tone] ?? $tones['neutral'];
@endphp
<table class="dashboard" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin: 4px 0 18px;">
@foreach (array_chunk($tiles, 2) as $pair)
<tr>
@foreach ($pair as $i => $tile)
<td width="50%" valign="top" style="padding: {{ $i === 0 ? '0 5px 10px 0' : '0 0 10px 5px' }};">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr><td style="background-color: {{ $t($tile['tone'])['bg'] }}; border-radius: 12px; padding: 14px 16px; border-top: 4px solid {{ $t($tile['tone'])['bar'] }};">
<p style="margin: 0 0 4px; font-size: 12px; line-height: 1.3; color: #56616A; text-transform: uppercase; letter-spacing: 0.04em; font-weight: 600;">{{ $tile['label'] }}</p>
<p class="dash-value" style="margin: 0; font-size: 21px; line-height: 1.25; font-weight: 700; color: {{ $t($tile['tone'])['fg'] }}; white-space: nowrap;">{{ $tile['value'] }}</p>
@if (! empty($tile['sub']))
<p style="margin: 4px 0 0; font-size: 12px; line-height: 1.3; color: #56616A;">{{ $tile['sub'] }}</p>
@endif
</td></tr></table>
</td>
@endforeach
@if (count($pair) === 1)
<td width="50%" style="padding: 0 0 10px 5px;">&nbsp;</td>
@endif
</tr>
@endforeach
</table>
@if ($chips !== [])
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin: 0 0 18px;">
@foreach ($chips as $chip)
<tr><td style="padding: 0 0 6px;">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr>
<td width="30" valign="middle" style="background-color: {{ $t($chip['tone'])['bg'] }}; border-radius: 10px 0 0 10px; padding: 9px 0 9px 12px; font-size: 15px; font-weight: 700; color: {{ $t($chip['tone'])['fg'] }};">{{ $chip['tone'] === 'good' ? '✓' : '!' }}</td>
<td valign="middle" style="background-color: {{ $t($chip['tone'])['bg'] }}; border-radius: 0 10px 10px 0; padding: 9px 12px 9px 4px; font-size: 14px; line-height: 1.4; color: #3B454C;"><strong style="color: {{ $t($chip['tone'])['fg'] }};">{{ $chip['label'] }}</strong> · {{ $chip['text'] }}</td>
</tr></table>
</td></tr>
@endforeach
</table>
@endif
@if ($bars !== [])
<p style="margin: 0 0 10px; font-size: 15px; font-weight: 700; color: #111417;">{{ $barsTitle }}</p>
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="margin: 0 0 18px;">
@foreach ($bars as $bar)
<tr><td style="padding: 0 0 12px;">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr>
<td style="font-size: 14px; line-height: 1.3; color: #111417; padding: 0 0 5px;">{{ $bar['label'] }}</td>
<td align="right" style="font-size: 13px; line-height: 1.3; color: #56616A; padding: 0 0 5px; white-space: nowrap;"><strong style="color: {{ $t($bar['tone'])['fg'] }};">{{ $bar['actual'] }}</strong>@if ($bar['planned'] !== null) / {{ $bar['planned'] }}@endif @if ($bar['pct_label'] !== null)<span style="color: {{ $t($bar['tone'])['fg'] }};"> · {{ $bar['pct_label'] }}</span>@endif</td>
</tr><tr><td colspan="2">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr>
@if ($bar['width'] > 0)
<td width="{{ $bar['width'] }}%" style="background-color: {{ $t($bar['tone'])['bar'] }}; height: 8px; font-size: 0; line-height: 0; border-radius: {{ $bar['width'] >= 100 ? '4px' : '4px 0 0 4px' }};">&nbsp;</td>
@endif
@if ($bar['width'] < 100)
<td style="background-color: #E7ECE9; height: 8px; font-size: 0; line-height: 0; border-radius: {{ $bar['width'] > 0 ? '0 4px 4px 0' : '4px' }};">&nbsp;</td>
@endif
</tr></table>
</td></tr></table>
</td></tr>
@endforeach
</table>
@endif
@if ($note)
<p style="margin: -6px 0 18px; font-size: 13px; line-height: 1.5; color: #56616A;">{{ $note }}</p>
@endif
