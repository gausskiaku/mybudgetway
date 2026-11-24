{{-- Privacy policy and terms of use ($page = privacy | terms), bilingual from lang/legal.php --}}
<x-layouts.public :title="__('legal.'.$page.'.title').' · MyBudgetWay'" :description="__('legal.'.$page.'.intro')">
    <article class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        <a href="{{ route('home') }}" class="inline-flex items-center gap-1 text-sm text-mint hover:underline"><x-icon name="chevron-left" class="size-4" /> {{ __('legal.back') }}</a>
        <h1 class="mt-4 text-3xl font-semibold">{{ __('legal.'.$page.'.title') }}</h1>
        <p class="mt-1 text-sm text-muted">{{ __('legal.updated', ['date' => \App\Modules\Shared\Support\Format::date('2026-11-24')]) }}</p>
        <p class="mt-6 text-muted">{{ __('legal.'.$page.'.intro') }}</p>
        @foreach (array_keys(trans('legal.'.$page.'.sections')) as $section)
            <section class="mt-8">
                <h2 class="text-lg font-semibold">{{ __('legal.'.$page.'.sections.'.$section.'.title') }}</h2>
                <p class="mt-2 leading-relaxed text-muted">{{ __('legal.'.$page.'.sections.'.$section.'.body') }}</p>
            </section>
        @endforeach
    </article>
</x-layouts.public>
