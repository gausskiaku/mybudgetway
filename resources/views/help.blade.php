<x-layouts.app :title="__('help.title')">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-semibold">{{ __('help.title') }}</h1>
            <p class="text-sm text-muted">{{ __('help.subtitle') }}</p>
        </div>
    </x-slot:header>

    <a href="{{ route('guide') }}" class="mb-6 flex items-center gap-3 rounded-[16px] border border-accent/40 bg-accent/10 p-4 hover:border-accent" data-testid="help-guide">
        <x-icon name="book" class="size-6 text-accent" />
        <span class="flex-1"><span class="block font-semibold">{{ __('guide.title') }}</span><span class="block text-sm text-muted">{{ __('guide.subtitle') }}</span></span>
        <x-icon name="chevron-right" class="size-4 text-muted" />
    </a>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-card :title="__('help.faq_title')" data-testid="help-faq">
            <div class="divide-y divide-line" x-data="{ open: null }">
                @foreach ($faq as $i => $item)
                    <div>
                        <button type="button" class="flex min-h-11 w-full items-center justify-between gap-3 py-3 text-left text-sm font-medium"
                                x-on:click="open = open === {{ $i }} ? null : {{ $i }}" x-bind:aria-expanded="open === {{ $i }}" aria-controls="help-faq-{{ $i }}">
                            {{ $item['q'] }} <x-icon name="chevron-down" class="size-4 shrink-0 text-muted" />
                        </button>
                        <div id="help-faq-{{ $i }}" x-show="open === {{ $i }}" x-cloak class="pb-3 text-sm text-muted">{{ $item['a'] }}</div>
                    </div>
                @endforeach
            </div>
        </x-card>

        <section id="contact" class="scroll-mt-20">
            <x-card :title="__('help.contact_title')" :subtitle="__('help.contact_subtitle')">
                @include('partials.contact-form', ['origin' => 'app', 'prefillName' => $user->name, 'prefillEmail' => $user->email])
            </x-card>
        </section>
    </div>
</x-layouts.app>
