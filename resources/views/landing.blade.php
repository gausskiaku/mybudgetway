@php
    use App\Modules\Shared\Support\Format;
    // Invented example figures for the product preview.
    $planned = [0, 420, 380, 900, 1350, 1700, 2100];
    $actual = [0, 300, -250, 180, 640, null, null];
    $projected = [null, null, null, null, 640, 1020, 1480];
    $w = 320; $h = 140; $min = -400; $max = 2200;
    $x = fn ($i) => 10 + $i * (($w - 20) / 6);
    $y = fn ($v) => $h - 10 - (($v - $min) / ($max - $min)) * ($h - 20);
    $path = function (array $values) use ($x, $y) {
        $d = '';
        foreach ($values as $i => $v) {
            if ($v === null) { continue; }
            $d .= ($d === '' ? 'M' : 'L').round($x($i), 1).' '.round($y($v), 1).' ';
        }
        return trim($d);
    };
    $zero = round($y(0), 1);
    // Admin-editable content (empty = built-in text).
    $show = (array) settings('landing.sections') + ['how' => true, 'features' => true, 'couples' => true, 'story' => true, 'privacy' => true, 'faq' => true];
    $faq = localized_setting('landing.faq') ?: array_map(fn ($i) => ['q' => __('landing.faq.q'.$i), 'a' => __('landing.faq.a'.$i)], range(1, 6));
    $canRegister = settings('access.registration') === 'open';
    $maintenance = \App\Modules\Platform\Http\Middleware\MaintenanceMode::active();
    $bars = [
        ['landing.preview.groceries', 'cart', 612, 900, 'normal', 68],
        ['landing.preview.transport', 'car', 268, 320, 'warning', 84],
        ['landing.preview.restaurants', 'utensils', 265, 250, 'exceeded', 100],
    ];
@endphp
<x-layouts.public>
    @push('head')
    {{-- Structured data: the site's name in Google results and what the app is. --}}
    @php
        $ld = [
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'WebSite', 'name' => brand_name(), 'url' => url('/'), 'inLanguage' => ['fr', 'en']],
                [
                    '@type' => 'WebApplication',
                    'name' => brand_name(),
                    'url' => url('/'),
                    'description' => __('landing.meta_description'),
                    'applicationCategory' => 'FinanceApplication',
                    'operatingSystem' => 'Web, Android, iOS',
                    'inLanguage' => ['fr', 'en'],
                    'image' => url('/og-image.png'),
                    'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'CAD'],
                ],
            ],
        ];
    @endphp
    <script type="application/ld+json" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endpush
    @if ($maintenance)
        <div class="border-b border-warning/30 bg-marker/25 px-4 py-3 text-center text-sm text-fg" role="status" data-testid="maintenance-banner">
            <x-icon name="tool" class="mr-1 inline size-4 text-warning" /> {{ localized_setting('maintenance.message', __('admin_settings.maintenance_default')) }}
        </div>
    @endif
    @php
        $heroTitle = localized_setting('landing.hero_title');
    @endphp
    {{-- Hero: one clear sentence, a real-looking page from the app, a note in the margin. --}}
    <section class="relative overflow-hidden">
        <div class="relative mx-auto grid max-w-6xl items-center gap-14 px-5 pb-20 pt-10 sm:px-6 lg:grid-cols-[1.05fr_1fr] lg:gap-16 lg:pb-28 lg:pt-20">
            <div>
                <p class="eyebrow flex items-center gap-2"><span class="h-px w-6 bg-line-strong"></span>{{ __('landing.hero.eyebrow') }}</p>
                <h1 class="mt-5 font-display text-[2.6rem] font-semibold leading-[1.04] tracking-[-0.03em] text-ink sm:text-[3.6rem] lg:text-[4.1rem]">
                    @if ($heroTitle)
                        {{ $heroTitle }}
                    @else
                        {{ __('landing.hero.title') }} <span class="marker italic font-medium">{{ __('landing.hero.title_mark') }}</span>
                    @endif
                </h1>
                <p class="mt-6 max-w-xl text-[1.0625rem] leading-relaxed text-muted sm:text-lg">{{ localized_setting('landing.hero_value', __('landing.hero.value')) }}</p>
                <div class="mt-9 flex flex-col gap-3 sm:flex-row sm:items-center">
                    @if ($canRegister)
                        <x-button :href="route('register')" size="lg" data-testid="cta-register" class="group">{{ localized_setting('landing.cta_primary', __('landing.hero.cta_primary')) }} <x-icon name="arrow-right" class="size-4 transition-transform group-hover:translate-x-0.5" /></x-button>
                    @endif
                    <a href="{{ route('login') }}" class="link-draw inline-flex h-12 items-center justify-center px-2 text-base font-medium text-fg sm:justify-start">{{ localized_setting('landing.cta_secondary', __('landing.hero.cta_secondary')) }}</a>
                </div>
                <p class="mt-6 flex items-center gap-2 text-sm text-muted"><x-icon name="shield" class="size-4 text-accent" /> {{ __('landing.hero.reassurance') }}</p>
            </div>

            {{-- Product preview: pure HTML/SVG with invented numbers --}}
            <div class="relative mx-auto w-full max-w-[30rem] lg:mx-0" role="img" aria-label="{{ __('landing.preview.aria') }}">
                <div class="absolute inset-0 translate-x-3 translate-y-3 rotate-[2.2deg] rounded-2xl border border-line bg-surface" aria-hidden="true"></div>
                <div class="relative -rotate-[0.8deg] rounded-2xl border border-line bg-card p-6 shadow-paper transition-transform duration-500 hover:rotate-0" aria-hidden="true">
                    <div class="flex items-center justify-between">
                        <span class="flex items-center gap-2 text-xs font-semibold"><span class="size-2 rounded-full bg-accent"></span>{{ __('landing.preview.space') }}</span>
                        <span class="font-display text-sm italic text-muted">{{ __('landing.preview.month') }}</span>
                    </div>
                    <p class="eyebrow mt-6">{{ __('landing.preview.projected') }}</p>
                    <p class="amount mt-1 font-display text-[2.6rem] font-semibold leading-none tracking-tight text-accent">+{{ Format::money('1480.00') }}</p>
                    <p class="mt-1 text-sm text-muted">{{ __('landing.preview.surplus') }}</p>

                    <svg viewBox="0 0 {{ $w }} {{ $h }}" class="mt-5 h-auto w-full overflow-visible">
                        <path d="M10 {{ $zero }} L{{ $w - 10 }} {{ $zero }}" stroke="var(--c-line-strong)" stroke-width="1" />
                        <path d="{{ $path($actual) }} L{{ round($x(4), 1) }} {{ $zero }} L10 {{ $zero }} Z" fill="var(--c-danger)" opacity="0.07" />
                        <path d="{{ $path($planned) }}" fill="none" stroke="var(--c-planned)" stroke-width="1.5" stroke-dasharray="5 4" />
                        <path d="{{ $path($actual) }}" fill="none" stroke="var(--c-accent)" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="draw-line" />
                        <path d="{{ $path($projected) }}" fill="none" stroke="var(--c-accent)" stroke-width="2" stroke-dasharray="1 5" stroke-linecap="round" />
                        <circle cx="{{ round($x(4), 1) }}" cy="{{ round($y(640), 1) }}" r="4.5" fill="var(--c-marker)" stroke="var(--c-card)" stroke-width="2" />
                    </svg>
                    <div class="mt-2 flex flex-wrap gap-4 text-xs text-muted">
                        <span class="flex items-center gap-1.5"><span class="w-4 border-t-[1.5px] border-dashed border-planned"></span>{{ __('landing.preview.legend_planned') }}</span>
                        <span class="flex items-center gap-1.5"><span class="h-[2.5px] w-4 rounded bg-accent"></span>{{ __('landing.preview.legend_actual') }}</span>
                        <span class="flex items-center gap-1.5"><span class="w-4 border-t-2 border-dotted border-accent"></span>{{ __('landing.preview.legend_projected') }}</span>
                    </div>

                    <ul class="mt-6 divide-y divide-line border-t border-line">
                        @foreach ($bars as [$label, $icon, $actualV, $plannedV, $status, $pct])
                            <li class="py-3">
                                <div class="flex items-center justify-between text-sm">
                                    <span class="flex items-center gap-2 font-medium"><x-icon :name="$icon" class="size-4 text-muted" />{{ __($label) }}</span>
                                    <span class="amount text-xs text-muted"><span class="font-semibold text-fg">{{ Format::money((string) $actualV) }}</span> / {{ Format::money((string) $plannedV) }}</span>
                                </div>
                                <div class="mt-2 flex items-center gap-3">
                                    <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-elevated">
                                        <div class="progress-fill h-full rounded-full {{ ['normal' => 'bg-accent', 'warning' => 'bg-warning', 'exceeded' => 'bg-danger'][$status] }}" style="--pct: {{ $pct }}%"></div>
                                    </div>
                                    <span class="w-16 text-right text-xs font-semibold {{ ['normal' => 'text-accent', 'warning' => 'text-warning', 'exceeded' => 'text-danger'][$status] }}">{{ __('landing.preview.'.$status) }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-right text-[11px] uppercase tracking-[0.12em] text-muted/80">{{ __('landing.preview.example') }}</p>
                </div>
                {{-- A sticky note in the margin --}}
                <p class="absolute -bottom-10 -left-3 max-w-[13.5rem] rotate-[-3deg] rounded-sm bg-marker px-4 py-3 font-display text-[15px] italic leading-snug text-[#3A2E12] shadow-[0_10px_20px_-10px_rgb(var(--c-shadow)/0.45)] sm:-left-10 lg:-bottom-8" aria-hidden="true">
                    {{ __('landing.preview.note') }}
                </p>
            </div>
        </div>
    </section>

    {{-- How it works: three numbered habits, set like a page of notes. --}}
    @if ($show['how'])
    <section id="how" class="scroll-mt-20 border-t border-line">
        <div class="mx-auto max-w-6xl px-5 py-20 sm:px-6 lg:py-24">
            <div class="reveal grid gap-6 lg:grid-cols-[1fr_2fr] lg:gap-16">
                <div>
                    <h2 class="font-display text-3xl font-semibold leading-tight tracking-tight text-ink sm:text-[2.5rem]">{{ __('landing.how.title') }}</h2>
                    <p class="mt-4 max-w-sm text-muted">{{ __('landing.how.subtitle') }}</p>
                </div>
                <ol class="grid gap-x-10 gap-y-10 sm:grid-cols-3">
                    @foreach ([1, 2, 3] as $n)
                        <li class="border-t-2 border-ink pt-5">
                            <span class="font-display text-[2.75rem] font-medium italic leading-none text-accent">{{ $n }}</span>
                            <h3 class="mt-4 text-lg font-semibold text-ink">{{ __('landing.how.step'.$n.'_title') }}</h3>
                            <p class="mt-2 text-[15px] leading-relaxed text-muted">{{ __('landing.how.step'.$n.'_text') }}</p>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </section>
    @endif

    {{-- Features: one idea told properly, then the rest as a well-kept list. --}}
    @if ($show['features'])
    <section id="features" class="scroll-mt-20 border-t border-line bg-surface">
        <div class="mx-auto max-w-6xl px-5 py-20 sm:px-6 lg:py-24">
            <div class="reveal max-w-2xl">
                <h2 class="font-display text-3xl font-semibold leading-tight tracking-tight text-ink sm:text-[2.5rem]">{{ __('landing.features.title') }}</h2>
                <p class="mt-4 text-muted">{{ __('landing.features.subtitle') }}</p>
            </div>

            {{-- The idea the app is built around: nothing is reset at the start of a month. --}}
            <div class="reveal mt-14 grid items-center gap-10 rounded-2xl border border-line bg-card p-6 shadow-paper sm:p-10 lg:grid-cols-2">
                <div>
                    <x-icon name="repeat" class="size-6 text-accent" />
                    <h3 class="mt-4 font-display text-2xl font-semibold tracking-tight text-ink">{{ __('landing.features.carry_title') }}</h3>
                    <p class="mt-3 leading-relaxed text-muted">{{ __('landing.features.carry_text') }}</p>
                </div>
                <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-3 text-sm" aria-hidden="true">
                    <div class="rounded-xl border border-line bg-surface p-4">
                        <p class="font-display italic text-muted">{{ __('landing.features.carry_jan') }}</p>
                        <p class="eyebrow mt-3">{{ __('landing.features.carry_end') }}</p>
                        <p class="amount mt-1 text-xl font-semibold text-danger">−{{ Format::money('1000.00') }}</p>
                    </div>
                    <svg viewBox="0 0 40 24" class="w-10 text-accent" fill="none"><path d="M2 12h32m-8-8 8 8-8 8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <div class="rounded-xl border border-line bg-surface p-4">
                        <p class="font-display italic text-muted">{{ __('landing.features.carry_feb') }}</p>
                        <p class="eyebrow mt-3">{{ __('landing.features.carry_start') }}</p>
                        <p class="amount mt-1 text-xl font-semibold text-danger"><span class="marker">−{{ Format::money('1000.00') }}</span></p>
                    </div>
                </div>
            </div>

            <dl class="reveal mt-14 grid gap-x-12 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([['three', 'chart'], ['alerts', 'alert'], ['spaces', 'users'], ['goals', 'target'], ['whatif', 'whatif'], ['app', 'phone'], ['lang', 'globe']] as [$key, $icon])
                    <div class="group">
                        <dt class="flex items-center gap-3 font-semibold text-ink">
                            <x-icon :name="$icon" class="size-5 shrink-0 text-accent transition-transform duration-300 group-hover:-rotate-6" />
                            {{ __('landing.features.'.$key.'_title') }}
                        </dt>
                        <dd class="mt-2 pl-8 text-[15px] leading-relaxed text-muted">{{ __('landing.features.'.$key.'_text') }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>
    @endif

    {{-- Couples and families --}}
    @if ($show['couples'])
    <section class="border-t border-line">
        <div class="mx-auto grid max-w-6xl items-center gap-14 px-5 py-20 sm:px-6 lg:grid-cols-2 lg:py-24">
            <div class="reveal">
                <h2 class="font-display text-3xl font-semibold leading-tight tracking-tight text-ink sm:text-[2.5rem]">{{ __('landing.couples.title') }}</h2>
                <p class="mt-4 leading-relaxed text-muted">{{ __('landing.couples.text') }}</p>
                <ul class="mt-8 space-y-3">
                    @foreach (['point1', 'point2', 'point3'] as $p)
                        <li class="flex items-start gap-3"><x-icon name="check" class="mt-0.5 size-5 shrink-0 text-accent" /> <span>{{ __('landing.couples.'.$p) }}</span></li>
                    @endforeach
                </ul>
            </div>
            {{-- A small shared ledger: who paid what this week. --}}
            <div class="reveal rounded-2xl border border-line bg-card p-6 shadow-paper" aria-hidden="true">
                <p class="font-display text-lg italic text-muted">{{ __('landing.couples.ledger_title') }}</p>
                <ul class="mt-4 divide-y divide-dashed divide-line-strong">
                    @foreach ([['A', 'bg-accent text-accent-contrast', 'landing.preview.groceries', '120.40'], ['S', 'bg-marker text-[#3A2E12]', 'landing.preview.transport', '64.00'], ['A', 'bg-accent text-accent-contrast', 'landing.preview.restaurants', '38.50'], [null, 'bg-elevated text-fg', 'landing.preview.groceries', '212.10']] as [$who, $tone, $cat, $amount])
                        <li class="flex items-center gap-4 py-3.5">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full font-display text-sm font-semibold {{ $tone }}">@if ($who){{ $who }}@else<x-icon name="home" class="size-4" />@endif</span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium">{{ __($cat) }}</span>
                                <span class="block text-xs text-muted">{{ $who ? ($who === 'A' ? 'Alex' : 'Sam') : __('landing.couples.household') }}</span>
                            </span>
                            <span class="amount font-semibold">−{{ Format::money($amount) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>
    @endif

    {{-- Why it exists: a short note from the people behind it. --}}
    @if ($show['story'])
    <section class="border-t border-line bg-surface" data-testid="landing-story">
        <div class="reveal mx-auto max-w-3xl px-5 py-20 sm:px-6 lg:py-24">
            <p class="eyebrow">{{ __('landing.story.eyebrow') }}</p>
            <h2 class="mt-4 font-display text-3xl font-semibold leading-tight tracking-tight text-ink sm:text-[2.5rem]">{{ __('landing.story.title') }}</h2>
            <div class="mt-8 space-y-5 font-display text-[1.2rem] leading-[1.7] text-fg/90 sm:text-[1.3rem]">
                <p class="first-letter:float-left first-letter:mr-3 first-letter:mt-1 first-letter:font-display first-letter:text-[3.6rem] first-letter:font-semibold first-letter:leading-[0.8] first-letter:text-accent">{{ __('landing.story.p1') }}</p>
                <p>{{ __('landing.story.p2') }}</p>
            </div>
            <p class="mt-8 flex items-center gap-3 text-sm text-muted"><x-brand :wordmark="false" mark="size-6" /> — {{ __('landing.story.signature') }}</p>
        </div>
    </section>
    @endif

    {{-- Privacy: a dark band, so the promise does not look like one more feature card. --}}
    @if ($show['privacy'])
    <section id="privacy" class="scroll-mt-20 bg-accent text-accent-contrast">
        <div class="mx-auto max-w-6xl px-5 py-20 sm:px-6 lg:py-24">
            <div class="reveal grid gap-12 lg:grid-cols-[1fr_1.4fr] lg:gap-16">
                <div>
                    <h2 class="font-display text-3xl font-semibold leading-tight tracking-tight sm:text-[2.5rem]">{{ __('landing.privacy.title') }}</h2>
                    <p class="mt-4 max-w-sm text-accent-contrast/75">{{ __('landing.privacy.subtitle') }}</p>
                </div>
                <ul class="grid gap-x-10 gap-y-8 sm:grid-cols-2">
                    @foreach ([['bank', 'lock'], ['sold', 'shield'], ['ai', 'x'], ['control', 'download']] as [$key, $icon])
                        <li class="border-t border-accent-contrast/20 pt-5">
                            <h3 class="flex items-center gap-2.5 font-semibold"><x-icon :name="$icon" class="size-5 text-marker" /> {{ __('landing.privacy.'.$key.'_title') }}</h3>
                            <p class="mt-2 text-[15px] leading-relaxed text-accent-contrast/75">{{ __('landing.privacy.'.$key.'_text') }}</p>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>
    @endif

    {{-- FAQ --}}
    @if ($show['faq'] && $faq)
    <section id="faq" class="scroll-mt-20">
        <div class="mx-auto grid max-w-6xl gap-10 px-5 py-20 sm:px-6 lg:grid-cols-[1fr_1.6fr] lg:gap-16 lg:py-24">
            <div class="reveal">
                <h2 class="font-display text-3xl font-semibold leading-tight tracking-tight text-ink sm:text-[2.5rem]">{{ __('landing.faq.title') }}</h2>
                <p class="mt-4 max-w-sm text-muted">{{ __('landing.faq.subtitle') }}</p>
            </div>
            <div class="reveal border-t border-ink" x-data="{ open: 1 }">
                @foreach ($faq as $n => $item)
                    @php($i = $n + 1)
                    <div class="border-b border-line">
                        <h3>
                            <button type="button" class="group flex w-full items-center justify-between gap-6 py-5 text-left text-[1.0625rem] font-semibold text-ink"
                                    x-on:click="open = open === {{ $i }} ? null : {{ $i }}" x-bind:aria-expanded="open === {{ $i }}" aria-controls="faq-{{ $i }}">
                                {{ $item['q'] }}
                                <span class="relative flex size-7 shrink-0 items-center justify-center rounded-full border border-line-strong text-muted transition-colors group-hover:border-ink group-hover:text-ink" aria-hidden="true">
                                    <span class="absolute h-px w-3 bg-current"></span>
                                    <span class="absolute h-3 w-px bg-current transition-transform duration-200" x-bind:class="open === {{ $i }} ? 'scale-y-0' : ''"></span>
                                </span>
                            </button>
                        </h3>
                        <div id="faq-{{ $i }}" x-show="open === {{ $i }}" x-transition.opacity.duration.200ms @if ($i !== 1) x-cloak @endif class="max-w-2xl pb-6 leading-relaxed text-muted">{{ $item['a'] }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    {{-- Contact --}}
    <section id="contact" class="scroll-mt-20 border-t border-line bg-surface">
        <div class="mx-auto grid max-w-6xl gap-10 px-5 py-20 sm:px-6 lg:grid-cols-[1fr_1.6fr] lg:gap-16 lg:py-24">
            <div class="reveal">
                <h2 class="font-display text-3xl font-semibold leading-tight tracking-tight text-ink sm:text-[2.5rem]">{{ __('contact.title') }}</h2>
                <p class="mt-4 max-w-sm text-muted">{{ __('contact.subtitle') }}</p>
            </div>
            <div class="reveal rounded-2xl border border-line bg-card p-6 shadow-paper sm:p-8 [&>form]:mt-0">
                @include('partials.contact-form', ['origin' => 'site'])
            </div>
        </div>
    </section>

    {{-- Final call to action --}}
    <section class="border-t border-line">
        <div class="reveal mx-auto max-w-4xl px-5 py-24 text-center sm:px-6 lg:py-32">
            <h2 class="font-display text-4xl font-semibold leading-[1.08] tracking-tight text-ink sm:text-[3.4rem]">{{ __('landing.final.title') }} <span class="marker italic font-medium">{{ __('landing.final.title_mark') }}</span></h2>
            <p class="mx-auto mt-5 max-w-md text-lg text-muted">{{ __('landing.final.text') }}</p>
            <x-button :href="route($canRegister ? 'register' : 'login')" size="lg" class="group mt-9">{{ $canRegister ? localized_setting('landing.cta_primary', __('landing.final.cta')) : __('landing.nav.login') }} <x-icon name="arrow-right" class="size-4 transition-transform group-hover:translate-x-0.5" /></x-button>
        </div>
    </section>
</x-layouts.public>
