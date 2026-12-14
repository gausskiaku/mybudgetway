@props(['name', 'label' => null, 'options' => [], 'value' => null, 'id' => null, 'placeholder' => null, 'hint' => null])
@php
    $id = $id ?? 'f_'.str_replace(['[', ']', '.'], '_', $name);
    $error = $errors->first($name);
    $current = (string) old($name, $value);
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    @if ($label)
        <label for="{{ $id }}" class="block text-sm font-medium text-fg">{{ $label }}</label>
    @endif
    <select id="{{ $id }}" name="{{ $name }}"
        @if ($error) aria-invalid="true" aria-describedby="{{ $id }}_error" @endif
        {{ $attributes->except('class')->merge(['class' => 'block w-full h-11 rounded-lg bg-card border px-3 text-fg shadow-[inset_0_1px_2px_rgb(var(--c-shadow)/0.05)] transition hover:border-line-strong focus:outline-none focus:border-accent focus:ring-3 focus:ring-accent/20 '.($error ? 'border-danger' : 'border-line')]) }}>
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optValue => $optLabel)
            <option value="{{ $optValue }}" @selected($current === (string) $optValue)>{{ $optLabel }}</option>
        @endforeach
    </select>
    @if ($error)
        <p id="{{ $id }}_error" class="flex items-center gap-1 text-sm text-danger" role="alert"><x-icon name="alert" class="size-4" /> {{ $error }}</p>
    @elseif ($hint)
        <p class="text-xs text-muted">{{ $hint }}</p>
    @endif
</div>
