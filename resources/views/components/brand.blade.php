@props(['mark' => 'size-7', 'text' => 'text-[19px]', 'wordmark' => true])
{{-- The house mark (a path that winds up to a coin) and the wordmark.
     A logo uploaded in the admin replaces the mark; a custom name is set as is. --}}
@php($name = brand_name())
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }}>
    @if (settings('brand.logo'))
        <img src="{{ brand_icon_url() }}" alt="" class="{{ $mark }} shrink-0 rounded-md object-contain">
    @else
        <svg viewBox="0 0 64 64" class="{{ $mark }} shrink-0" aria-hidden="true">
            <rect width="64" height="64" rx="15" fill="var(--c-accent)"/>
            <path d="M15 47.5c9.5 0 9-13 17.5-13S41 22 49 22" fill="none" stroke="var(--c-accent-contrast)" stroke-width="6" stroke-linecap="round"/>
            <circle cx="49" cy="22" r="7" fill="var(--c-marker)"/>
        </svg>
    @endif
    @if ($wordmark)
        @if ($name === 'MyBudgetWay')
            <span class="font-display {{ $text }} font-semibold leading-none tracking-tight text-ink">MyBudget<em class="font-medium text-accent">Way</em></span>
        @else
            <span class="font-display {{ $text }} truncate font-semibold leading-none tracking-tight text-ink">{{ $name }}</span>
        @endif
    @endif
</span>
