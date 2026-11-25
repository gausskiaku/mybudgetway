@props(['title' => null, 'subtitle' => null, 'padding' => 'p-4 sm:p-5'])
<section {{ $attributes->merge(['class' => 'rounded-[16px] bg-card border border-line/60 '.$padding]) }}>
    @if ($title || isset($actions))
        <header class="mb-3 flex items-start justify-between gap-3 {{ $padding === 'p-0' ? 'px-4 pt-4 sm:px-5' : '' }}">
            <div>
                @if ($title)<h2 class="text-base font-semibold text-fg">{{ $title }}</h2>@endif
                @if ($subtitle)<p class="text-sm text-muted">{{ $subtitle }}</p>@endif
            </div>
            @isset($actions)<div class="flex shrink-0 items-center gap-2">{{ $actions }}</div>@endisset
        </header>
    @endif
    {{ $slot }}
</section>
