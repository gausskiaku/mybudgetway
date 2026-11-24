{{-- Privacy policy and terms of use ($page = privacy | terms). The admin can
     replace the built-in text with Markdown (raw HTML is stripped). --}}
@php($custom = localized_setting('legal.'.$page))
<x-layouts.public :title="__('legal.'.$page.'.title').' · '.brand_name()" :description="__('legal.'.$page.'.intro')">
    <article class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        <a href="{{ route('home') }}" class="inline-flex items-center gap-1 text-sm text-mint hover:underline"><x-icon name="chevron-left" class="size-4" /> {{ __('legal.back') }}</a>
        <h1 class="mt-4 text-3xl font-semibold">{{ __('legal.'.$page.'.title') }}</h1>
        @if ($custom)
            <div class="legal-md mt-6" data-testid="legal-custom">
                {!! \Illuminate\Support\Str::markdown($custom, ['html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]) !!}
            </div>
        @else
            <p class="mt-1 text-sm text-muted">{{ __('legal.updated', ['date' => \App\Modules\Shared\Support\Format::date('2026-11-24')]) }}</p>
            <p class="mt-6 text-muted">{{ __('legal.'.$page.'.intro') }}</p>
            @foreach (array_keys(trans('legal.'.$page.'.sections')) as $section)
                <section class="mt-8">
                    <h2 class="text-lg font-semibold">{{ __('legal.'.$page.'.sections.'.$section.'.title') }}</h2>
                    <p class="mt-2 leading-relaxed text-muted">{{ __('legal.'.$page.'.sections.'.$section.'.body') }}</p>
                </section>
            @endforeach
        @endif
        @if (settings('brand.support_email'))
            <p class="mt-10 text-sm text-muted">{{ __('legal.contact') }} <a class="text-mint hover:underline" href="mailto:{{ settings('brand.support_email') }}">{{ settings('brand.support_email') }}</a></p>
        @endif
    </article>
</x-layouts.public>
