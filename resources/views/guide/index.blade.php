<x-layouts.public :title="__('guide.title').' · '.brand_name()" :description="__('guide.subtitle')">
    <div class="mx-auto max-w-5xl px-4 py-10 sm:px-6" x-data="{ q: '', has(t) { const n = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); return n(t).includes(n(this.q.trim())); } }">
        @auth<a href="{{ route('app') }}" class="inline-flex min-h-11 items-center gap-1 text-sm text-mint hover:underline"><x-icon name="chevron-left" class="size-4" /> {{ __('guide.back_app') }}</a>@endauth
        <h1 class="mt-2 text-3xl font-semibold">{{ __('guide.title') }}</h1>
        <p class="mt-2 text-muted">{{ __('guide.subtitle') }}</p>
        <label class="relative mt-6 block">
            <span class="sr-only">{{ __('guide.search') }}</span>
            <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-muted" />
            <input type="search" x-model="q" placeholder="{{ __('guide.search') }}" autocomplete="off" class="block h-12 w-full rounded-[12px] border border-line bg-surface pl-10 pr-3 text-base">
        </label>
        @foreach ($groups as $group => $topics)
            <section class="mt-8">
                <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-muted">{{ __('guide.groups.'.$group) }}</h2>
                <ul class="grid gap-3 sm:grid-cols-2">
                    @foreach ($topics as $key => $t)
                        <li x-show="has(@js($t['title'].' '.$t['summary']))">
                            <a href="{{ route('guide.show', $key) }}" class="flex h-full items-start gap-3 rounded-[16px] border border-line/60 bg-card p-4 hover:border-accent/50" data-testid="guide-topic">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-[12px] bg-accent/15 text-accent"><x-icon :name="$t['icon']" /></span>
                                <span><span class="block font-semibold">{{ $t['title'] }}</span><span class="mt-0.5 block text-sm text-muted">{{ $t['summary'] }}</span></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        <p class="mt-10 text-sm text-muted">{{ __('guide.not_found') }} <a href="{{ auth()->check() ? route('help') : route('home').'#contact' }}" class="text-mint underline">{{ __('guide.contact') }}</a></p>
    </div>
</x-layouts.public>
