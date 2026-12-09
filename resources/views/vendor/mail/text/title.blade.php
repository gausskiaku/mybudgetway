@props(['eyebrow' => null, 'tone' => null])
{{ $slot }}
{{ str_repeat('=', mb_strlen(trim(strip_tags((string) $slot)))) }}
