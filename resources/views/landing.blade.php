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
    $show = (array) settings('landing.sections') + ['how' => true, 'features' => true, 'couples' => true, 'privacy' => true, 'faq' => true];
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
    @if ($maintenance)
        <div class="border-b border-warning/40 bg-warning/15 px-4 py-3 text-center text-sm text-fg" role="status" data-testid="maintenance-banner">
            <x-icon name="tool" class="mr-1 inline size-4 text-warning" /> {{ localized_setting('maintenance.message', __('admin_settings.maintenance_default')) }}
        </div>
    @endif
    {{-- Hero --}}
    <section class="relative overflow-hidden">
        <div class="pointer-events-none absolute inset-x-0 -top-40 h-[480px] bg-[radial-gradient(ellipse_at_top,rgba(57,185,130,0.22),transparent_60%)]" aria-hidden="true"></div>
        <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pb-16 pt-12 sm:px-6 lg:grid-cols-2 lg:pt-20">
            <div>
                <p class="mb-4 inline-flex items-center gap-2 rounded-full border border-line bg-surface px-3 py-1 text-xs font-medium text-mint">
                    <x-icon name="sparkle" class="size-3.5" /> {{ __('landing.hero.eyebrow') }}
                </p>
                <h1 class="text-4xl font-bold leading-tight tracking-tight sm:text-5xl">
                    <span class="block text-fg">{{ brand_name() }}</span>
                    <span class="mt-2 block bg-gradient-to-r from-accent to-mint bg-clip-text text-3xl text-transparent sm:text-4xl">{{ localized_setting('landing.hero_title', __('landing.hero.title')) }}</span>
                </h1>
                <p class="mt-5 max-w-xl text-lg text-muted">{{ localized_setting('landing.hero_value', __('landing.hero.value')) }}</p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    @if ($canRegister)
                        <x-button :href="route('register')" size="lg" data-testid="cta-register">{{ localized_setting('landing.cta_primary', __('landing.hero.cta_primary')) }}</x-button>
                    @endif
                    <x-button :href="route('login')" variant="secondary" size="lg">{{ localized_setting('landing.cta_secondary', __('landing.hero.cta_secondary')) }}</x-button>
                </div>
                <p class="mt-4 flex items-center gap-2 text-xs text-muted"><x-icon name="shield" class="size-4 text-accent" /> {{ __('landing.hero.reassurance') }}</p>
            </div>

            {{-- Product preview: pure HTML/SVG with invented numbers --}}
            <div class="relative" role="img" aria-label="{{ __('landing.preview.aria') }}">
                <div class="absolute -inset-4 rounded-[28px] bg-accent/10 blur-2xl" aria-hidden="true"></div>
                <div class="relative rounded-[20px] border border-line bg-card p-5 shadow-2xl shadow-black/40" aria-hidden="true">
                    <div class="flex items-center justify-between">
                        <span class="flex items-center gap-2 rounded-full bg-surface px-3 py-1 text-xs font-semibold"><span class="size-2 rounded-full bg-[#5B9BD5]"></span>{{ __('landing.preview.space') }}</span>
                        <span class="text-xs text-muted">{{ __('landing.preview.month') }}</span>
                    </div>
                    <p class="mt-4 text-xs text-muted">{{ __('landing.preview.projected') }}</p>
                    <p class="amount text-3xl font-semibold text-accent">+{{ Format::money('1480.00') }} <span class="text-xs font-medium opacity-80">{{ __('landing.preview.surplus') }}</span></p>

                    <svg viewBox="0 0 {{ $w }} {{ $h }}" class="mt-4 h-36 w-full">
                        <path d="M10 {{ $zero }} L{{ $w - 10 }} {{ $zero }}" stroke="var(--c-muted)" stroke-width="1" opacity="0.5" />
                        <path d="{{ $path($actual) }} L{{ round($x(4), 1) }} {{ $zero }} L10 {{ $zero }} Z" fill="var(--c-danger)" opacity="0.08" />
                        <path d="{{ $path($planned) }}" fill="none" stroke="var(--c-planned)" stroke-width="2" stroke-dasharray="6 4" />
                        <path d="{{ $path($actual) }}" fill="none" stroke="var(--c-accent)" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
                        <path d="{{ $path($projected) }}" fill="none" stroke="var(--c-mint)" stroke-width="2.5" stroke-dasharray="2 4" stroke-linecap="round" />
                        <circle cx="{{ round($x(4), 1) }}" cy="{{ round($y(640), 1) }}" r="4" fill="var(--c-accent)" />
                    </svg>
                    <div class="mt-2 flex flex-wrap gap-4 text-[11px] text-muted">
                        <span class="flex items-center gap-1.5"><span class="h-0.5 w-4 border-t-2 border-dashed border-planned"></span>{{ __('landing.preview.legend_planned') }}</span>
                        <span class="flex items-center gap-1.5"><span class="h-0.5 w-4 bg-accent"></span>{{ __('landing.preview.legend_actual') }}</span>
                        <span class="flex items-center gap-1.5"><span class="h-0.5 w-4 border-t-2 border-dotted border-mint"></span>{{ __('landing.preview.legend_projected') }}</span>
                    </div>

                    <ul class="mt-5 space-y-3">
                        @foreach ($bars as [$label, $icon, $actualV, $plannedV, $status, $pct])
                            <li>
                                <div class="flex items-center justify-between text-sm">
                                    <span class="flex items-center gap-2"><x-icon :name="$icon" class="size-4 text-muted" />{{ __($label) }}</span>
                                    <span class="amount text-xs text-muted"><span class="text-fg">{{ Format::money((string) $actualV) }}</span> / {{ Format::money((string) $plannedV) }}</span>
                                </div>
                                <div class="mt-1.5 flex items-center gap-2">
                                    <div class="h-2 flex-1 overflow-hidden rounded-full bg-elevated">
                                        <div class="progress-fill h-full rounded-full {{ ['normal' => 'bg-accent', 'warning' => 'bg-warning', 'exceeded' => 'bg-danger'][$status] }}" style="--pct: {{ $pct }}%"></div>
                                    </div>
                                    <span class="w-20 text-right text-[11px] font-medium {{ ['normal' => 'text-accent', 'warning' => 'text-warning', 'exceeded' => 'text-danger'][$status] }}">{{ __('landing.preview.'.$status) }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-4 text-right text-[10px] uppercase tracking-wide text-muted/70">{{ __('landing.preview.example') }}</p>
                </div>
            </div>
        </div>
    </section>

    {{-- How it works --}}
    @if ($show['how'])
    <section id="how" class="scroll-mt-20 border-t border-line/60 bg-surface/40">
        <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
            <h2 class="text-2xl font-semibold sm:text-3xl">{{ __('landing.how.title') }}</h2>
            <p class="mt-2 max-w-2xl text-muted">{{ __('landing.how.subtitle') }}</p>
            <ol class="mt-10 grid gap-6 md:grid-cols-3">
                @foreach ([['income', 1], ['calendar', 2], ['chart', 3]] as [$icon, $n])
                    <li class="rounded-[16px] border border-line bg-card p-6">
                        <div class="flex items-center gap-3">
                            <span class="flex size-9 items-center justify-center rounded-full bg-accent text-sm font-bold text-accent-contrast">{{ $n }}</span>
                            <x-icon :name="$icon" class="size-5 text-mint" />
                        </div>
                        <h3 class="mt-4 text-lg font-semibold">{{ __('landing.how.step'.$n.'_title') }}</h3>
                        <p class="mt-2 text-sm text-muted">{{ __('landing.how.step'.$n.'_text') }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    @endif

    {{-- Features --}}
    @if ($show['features'])
    <section id="features" class="scroll-mt-20">
        <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
            <h2 class="text-2xl font-semibold sm:text-3xl">{{ __('landing.features.title') }}</h2>
            <p class="mt-2 max-w-2xl text-muted">{{ __('landing.features.subtitle') }}</p>
            <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([['carry', 'repeat'], ['three', 'chart'], ['alerts', 'alert'], ['spaces', 'users'], ['goals', 'target'], ['whatif', 'whatif'], ['lang', 'globe'], ['app', 'phone']] as [$key, $icon])
                    <div class="rounded-[16px] border border-line bg-card p-5">
                        <div class="flex size-10 items-center justify-center rounded-[12px] bg-accent/15 text-accent"><x-icon :name="$icon" /></div>
                        <h3 class="mt-4 font-semibold">{{ __('landing.features.'.$key.'_title') }}</h3>
                        <p class="mt-1.5 text-sm text-muted">{{ __('landing.features.'.$key.'_text') }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    @endif

    {{-- Couples and families --}}
    @if ($show['couples'])
    <section class="border-y border-line/60 bg-surface/40">
        <div class="mx-auto grid max-w-6xl items-center gap-10 px-4 py-16 sm:px-6 lg:grid-cols-2">
            <div>
                <h2 class="text-2xl font-semibold sm:text-3xl">{{ __('landing.couples.title') }}</h2>
                <p class="mt-3 text-muted">{{ __('landing.couples.text') }}</p>
                <ul class="mt-6 space-y-2 text-sm">
                    @foreach (['point1', 'point2', 'point3'] as $p)
                        <li class="flex items-center gap-2"><x-icon name="check" class="size-4 text-accent" /> {{ __('landing.couples.'.$p) }}</li>
                    @endforeach
                </ul>
            </div>
            <div class="grid grid-cols-2 gap-3" aria-hidden="true">
                @foreach ([['A', '#39B982', 'landing.preview.groceries', '120.40'], ['S', '#C678DD', 'landing.preview.transport', '64.00'], ['A', '#39B982', 'landing.preview.restaurants', '38.50'], ['⌂', '#5B9BD5', 'landing.preview.groceries', '212.10']] as [$who, $color, $cat, $amount])
                    <div class="rounded-[16px] border border-line bg-card p-4">
                        <span class="flex size-8 items-center justify-center rounded-full text-xs font-bold" style="background: {{ $color }}26; color: {{ $color }}">{{ $who }}</span>
                        <p class="mt-3 text-sm">{{ __($cat) }}</p>
                        <p class="amount font-semibold">−{{ Format::money($amount) }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    @endif

    {{-- Privacy and security --}}
    @if ($show['privacy'])
    <section id="privacy" class="scroll-mt-20">
        <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
            <h2 class="text-2xl font-semibold sm:text-3xl">{{ __('landing.privacy.title') }}</h2>
            <p class="mt-2 max-w-2xl text-muted">{{ __('landing.privacy.subtitle') }}</p>
            <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([['bank', 'lock'], ['sold', 'shield'], ['ai', 'x'], ['control', 'download']] as [$key, $icon])
                    <div class="rounded-[16px] border border-line bg-card p-5">
                        <x-icon :name="$icon" class="size-6 text-mint" />
                        <h3 class="mt-3 font-semibold">{{ __('landing.privacy.'.$key.'_title') }}</h3>
                        <p class="mt-1.5 text-sm text-muted">{{ __('landing.privacy.'.$key.'_text') }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    @endif

    {{-- FAQ --}}
    @if ($show['faq'] && $faq)
    <section id="faq" class="scroll-mt-20 border-t border-line/60 bg-surface/40">
        <div class="mx-auto max-w-3xl px-4 py-16 sm:px-6">
            <h2 class="text-2xl font-semibold sm:text-3xl">{{ __('landing.faq.title') }}</h2>
            <div class="mt-8 divide-y divide-line rounded-[16px] border border-line bg-card" x-data="{ open: 1 }">
                @foreach ($faq as $n => $item)
                    @php($i = $n + 1)
                    <div>
                        <h3>
                            <button type="button" class="flex w-full items-center justify-between gap-4 px-5 py-4 text-left font-medium"
                                    x-on:click="open = open === {{ $i }} ? null : {{ $i }}" x-bind:aria-expanded="open === {{ $i }}" aria-controls="faq-{{ $i }}">
                                {{ $item['q'] }}
                                <x-icon name="chevron-down" class="size-5 shrink-0 text-muted transition-transform" x-bind:class="open === {{ $i }} ? 'rotate-180' : ''" />
                            </button>
                        </h3>
                        <div id="faq-{{ $i }}" x-show="open === {{ $i }}" @if ($i !== 1) x-cloak @endif class="px-5 pb-5 text-sm text-muted">{{ $item['a'] }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    @endif

    {{-- Contact --}}
    <section id="contact" class="scroll-mt-20 border-t border-line/60">
        <div class="mx-auto max-w-2xl px-4 py-16 sm:px-6">
            <h2 class="text-2xl font-semibold sm:text-3xl">{{ __('contact.title') }}</h2>
            <p class="mt-2 text-muted">{{ __('contact.subtitle') }}</p>
            @if (session('contact_sent'))
                <p class="mt-6 rounded-[12px] border border-accent/40 bg-accent/10 px-4 py-3 text-sm" role="status" data-testid="contact-sent">{{ __('contact.sent') }}</p>
            @else
                <form method="POST" action="{{ route('contact.store') }}" class="mt-6 space-y-3" data-testid="contact-form">
                    @csrf
                    <div class="hidden" aria-hidden="true">
                        <label for="contact_website">{{ __('auth.honeypot_label') }}</label>
                        <input type="text" id="contact_website" name="{{ \App\Modules\Identity\Support\RegistrationGuard::HONEYPOT }}" tabindex="-1" autocomplete="off" aria-hidden="true">
                    </div>
                    <input type="hidden" name="{{ \App\Modules\Identity\Support\RegistrationGuard::TIMESTAMP }}" value="{{ \App\Modules\Identity\Support\RegistrationGuard::token() }}">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-input name="name" id="contact_name" :label="__('contact.name')" maxlength="80" autocomplete="name" required />
                        <x-input name="email" id="contact_email" type="email" :label="__('contact.email')" maxlength="255" autocomplete="email" required />
                    </div>
                    <x-input name="subject" id="contact_subject" :label="__('contact.subject')" maxlength="120" required />
                    <div class="space-y-1.5">
                        <label for="contact_message" class="block text-sm font-medium">{{ __('contact.message') }}</label>
                        <textarea id="contact_message" name="message" rows="5" minlength="10" maxlength="4000" required class="block w-full rounded-[12px] border border-line bg-surface px-3 py-2 text-fg">{{ old('message') }}</textarea>
                        @error('message')<p class="text-sm text-danger" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <x-button size="lg" icon="check" class="w-full sm:w-auto">{{ __('contact.send') }}</x-button>
                </form>
            @endif
        </div>
    </section>

    {{-- Final call to action --}}
    <section>
        <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
            <div class="rounded-[24px] border border-accent/30 bg-gradient-to-br from-accent/20 via-card to-card px-6 py-12 text-center">
                <h2 class="text-2xl font-semibold sm:text-3xl">{{ __('landing.final.title') }}</h2>
                <p class="mt-2 text-muted">{{ __('landing.final.text') }}</p>
                <x-button :href="route($canRegister ? 'register' : 'login')" size="lg" class="mt-6">{{ $canRegister ? localized_setting('landing.cta_primary', __('landing.final.cta')) : __('landing.nav.login') }}</x-button>
            </div>
        </div>
    </section>
</x-layouts.public>
