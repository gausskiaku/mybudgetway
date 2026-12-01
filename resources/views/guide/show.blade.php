<x-layouts.public :title="$page['title'].' · '.brand_name()" :description="$page['summary']">
    <article class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
        <div class="flex flex-wrap gap-x-5">
            <a href="{{ route('guide') }}" class="inline-flex min-h-11 items-center gap-1 text-sm text-mint hover:underline"><x-icon name="chevron-left" class="size-4" /> {{ __('guide.title') }}</a>
            @auth<a href="{{ route('app') }}" class="inline-flex min-h-11 items-center text-sm text-muted hover:underline">{{ __('guide.back_app') }}</a>@endauth
        </div>
        <h1 class="mt-2 text-3xl font-semibold">{{ $page['title'] }}</h1>
        <p class="mt-2 text-lg text-muted">{{ $page['summary'] }}</p>
        <div class="legal-md guide-md mt-6">{!! $page['html'] !!}</div>
        <nav class="mt-12 grid grid-cols-2 gap-3 border-t border-line pt-6 text-sm" aria-label="{{ __('guide.title') }}">
            <span>@if ($previous)<a href="{{ route('guide.show', $previous['key']) }}" class="block rounded-[12px] border border-line p-3 hover:border-accent/50"><span class="block text-xs text-muted">{{ __('common.previous') }}</span>{{ $previous['title'] }}</a>@endif</span>
            <span>@if ($next)<a href="{{ route('guide.show', $next['key']) }}" class="block rounded-[12px] border border-line p-3 text-right hover:border-accent/50"><span class="block text-xs text-muted">{{ __('common.next') }}</span>{{ $next['title'] }}</a>@endif</span>
        </nav>
    </article>
</x-layouts.public>
