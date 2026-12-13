{{-- Too many attempts: translated, styled, with the wait time in minutes. --}}
@php
    $retry = (int) ($exception?->getHeaders()['Retry-After'] ?? 60);
    $minutes = max(1, (int) ceil($retry / 60));
@endphp
<x-layouts.guest :title="__('errors.too_many_title')">
    <div class="rounded-xl border border-line bg-card p-6 text-center" data-testid="error-429">
        <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-warning/15 text-warning"><x-icon name="clock" /></span>
        <h1 class="mt-4 text-xl font-semibold">{{ __('errors.too_many_title') }}</h1>
        <p class="mt-2 text-muted">{{ trans_choice('errors.too_many_text', $minutes, ['minutes' => $minutes]) }}</p>
        <x-site.button :href="url()->previous() !== url()->current() ? url()->previous() : route('home')" variant="secondary" class="mt-6 w-full">{{ __('errors.back') }}</x-site.button>
    </div>
</x-layouts.guest>
