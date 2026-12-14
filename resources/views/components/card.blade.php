@props(['title' => null, 'subtitle' => null, 'padding' => 'p-4 sm:p-5'])
<section {{ $attributes->merge(['class' => 'rounded-xl bg-card border border-line shadow-paper '.$padding]) }}>
    @if ($title || isset($actions))
        <header class="mb-3 flex items-start justify-between gap-3 {{ $padding === 'p-0' ? 'px-4 pt-4 sm:px-5' : '' }}">
            <div>
                @if ($title)<h2 class="text-[15px] font-semibold tracking-[-0.005em] text-ink">{{ $title }}</h2>@endif
                @if ($subtitle)<p class="mt-0.5 text-sm text-muted">{{ $subtitle }}</p>@endif
            </div>
            @isset($actions)<div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>@endisset
        </header>
    @endif
    {{ $slot }}
</section>
