@props(['tiles' => [], 'chips' => [], 'gauges' => [], 'mail' => null, 'bars' => [], 'barsTitle' => null, 'note' => null])
@foreach ($tiles as $tile)
{{ $tile['label'] }}{{ __('recap.pdf.colon') }} {{ $tile['value'] }}@if (! empty($tile['sub'])) ({{ $tile['sub'] }})@endif

@endforeach
@foreach ($chips as $chip)
{{ $chip['tone'] === 'good' ? '✓' : '!' }} {{ $chip['label'] }} · {{ $chip['text'] }}
@endforeach
@if ($bars !== [])

{{ $barsTitle }}
@foreach ($bars as $bar)
- {{ $bar['label'] }}{{ __('recap.pdf.colon') }} {{ $bar['actual'] }}@if ($bar['planned'] !== null) / {{ $bar['planned'] }}@endif @if ($bar['pct_label'] !== null)({{ $bar['pct_label'] }})@endif

@endforeach
@endif
@if ($note)
{{ $note }}
@endif
