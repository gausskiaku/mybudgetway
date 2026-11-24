<?php

it('serves a localized, installable manifest', function () {
    $json = $this->withHeader('Accept-Language', 'fr')->get('/manifest.webmanifest')
        ->assertOk()->assertHeader('content-type', 'application/manifest+json')->json();

    expect($json['display'])->toBe('standalone')
        ->and($json['start_url'])->toBe('/app')
        ->and($json['lang'])->toBe('fr')
        ->and(collect($json['icons'])->pluck('sizes')->all())->toContain('192x192', '512x512')
        ->and(collect($json['icons'])->pluck('purpose')->all())->toContain('maskable');

    foreach ($json['icons'] as $icon) {
        expect(file_exists(public_path(ltrim($icon['src'], '/'))))->toBeTrue($icon['src']);
    }
});

it('ships a service worker that never caches pages or financial data', function () {
    $sw = file_get_contents(public_path('sw.js'));

    expect($sw)->toContain("'/offline'")
        ->toContain('/build/assets/')
        ->not->toContain("'/w/")
        ->not->toContain('/livewire/')
        ->not->toContain('/reports');

    // Navigations go to the network; only the offline page is a fallback.
    expect($sw)->toContain("request.mode === 'navigate'")->toContain("caches.match('/offline')");
});

it('renders the offline page in both languages', function () {
    $this->withHeader('Accept-Language', 'en')->get('/offline')->assertOk()->assertSee(__('common.offline_title', [], 'en'));
    $this->flushSession();
    $this->withHeader('Accept-Language', 'fr')->get('/offline')->assertOk()->assertSee(__('common.offline_title', [], 'fr'));
});

it('links the manifest and icons from every layout', function () {
    $this->get('/login')->assertSee('rel="manifest"', false)->assertSee('apple-touch-icon', false);
});
