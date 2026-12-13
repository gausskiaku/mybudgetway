@props([
    'name',
    'label' => null,
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'id' => null,
    'bag' => 'default',
])
@php
    $id = $id ?? 'f_'.str_replace(['[', ']', '.'], '_', $name);
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $error = $errors->getBag($bag)->first($errorKey);
    $current = $type === 'password' ? null : old($errorKey, $value);
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    @if ($label)
        <label for="{{ $id }}" class="block text-sm font-medium text-fg">{{ $label }}</label>
    @endif
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="{{ $type }}"
        @if (! is_null($current)) value="{{ $current }}" @endif
        @if ($error) aria-invalid="true" aria-describedby="{{ $id }}_error" @elseif ($hint) aria-describedby="{{ $id }}_hint" @endif
        {{ $attributes->except('class')->merge(['class' => 'block w-full h-11 rounded-lg bg-card border px-3 text-fg shadow-[inset_0_1px_2px_rgb(var(--c-shadow)/0.05)] transition hover:border-line-strong placeholder:text-muted/70 focus:outline-none focus:border-accent focus:ring-3 focus:ring-accent/20 '.($error ? 'border-danger' : 'border-line')]) }}
    >
    @if ($error)
        <p id="{{ $id }}_error" class="flex items-center gap-1 text-sm text-danger" role="alert">
            <x-icon name="alert" class="size-4 shrink-0" /> {{ $error }}
        </p>
    @elseif ($hint)
        <p id="{{ $id }}_hint" class="text-xs text-muted">{{ $hint }}</p>
    @endif
</div>
