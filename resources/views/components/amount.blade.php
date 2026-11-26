@props([
    'value' => '0',
    'currency' => 'CAD',
    'kind' => 'balance',      // balance | income | expense | plain
    'size' => 'md',           // sm | md | lg | xl
    'showLabel' => true,
    'label' => null,          // override text label
])
@php
    $dec = \Brick\Math\BigDecimal::of((string) ($value ?? '0'));
    $sign = $dec->getSign();
    $sizes = ['sm' => 'text-sm', 'md' => 'text-base', 'lg' => 'text-base min-[400px]:text-lg sm:text-xl', 'xl' => 'text-[28px] sm:text-[40px] leading-tight'];

    if ($kind === 'balance') {
        $color = $sign > 0 ? 'text-accent' : ($sign < 0 ? 'text-danger' : 'text-muted');
        $text = $label ?? ($sign > 0 ? __('finance.surplus') : ($sign < 0 ? __('finance.deficit') : __('finance.balanced')));
        $formatted = \App\Modules\Shared\Support\Format::money($dec, $currency, signed: true);
    } elseif ($kind === 'income') {
        $color = 'text-accent';
        $text = $label ?? __('finance.income');
        $formatted = \App\Modules\Shared\Support\Format::money($dec, $currency);
    } elseif ($kind === 'expense') {
        $color = 'text-fg';
        $text = $label ?? __('finance.expense');
        $formatted = \App\Modules\Shared\Support\Format::money($dec, $currency);
    } else {
        $color = 'text-fg';
        $text = $label;
        $formatted = \App\Modules\Shared\Support\Format::money($dec, $currency);
    }
@endphp
<span {{ $attributes->merge(['class' => 'amount inline-flex flex-wrap items-baseline gap-x-1.5 font-semibold '.$color.' '.($sizes[$size] ?? $sizes['md'])]) }}>
    <span class="whitespace-nowrap">{{ $formatted }}</span>
    @if ($text)
        <span class="{{ $showLabel ? 'text-xs font-medium opacity-80' : 'sr-only' }}">{{ $text }}</span>
    @endif
</span>
