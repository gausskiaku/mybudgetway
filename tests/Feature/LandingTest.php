<?php

use App\Modules\Identity\Models\User;
use Illuminate\Support\Arr;

it('shows the public landing page in English', function () {
    $html = $this->withHeader('Accept-Language', 'en')->get('/')->assertOk()->getContent();

    expect($html)->toContain('<html lang="en"')
        ->toContain('Know where your money is going')
        ->toContain(__('landing.hero.cta_primary', [], 'en'))
        ->toContain(route('register'))
        ->toContain(route('login'))
        ->toContain('id="how"')->toContain('id="features"')->toContain('id="privacy"')->toContain('id="faq"')
        ->toContain(__('landing.couples.title', [], 'en'))
        ->toContain(route('privacy'))->toContain(route('terms'));
});

it('shows the landing page in French with the language toggle', function () {
    $html = $this->withHeader('Accept-Language', 'fr-CA')->get('/')->assertOk()->getContent();

    expect($html)->toContain('<html lang="fr"')
        ->toContain('Sachez où va votre argent')
        ->toContain(__('landing.hero.cta_primary', [], 'fr'))
        ->toContain(route('locale.switch', 'en'));

    $this->post(route('locale.switch', 'en'));
    $this->get('/')->assertSee('Know where your money is going');
});

it('has SEO and Open Graph tags and no external resources', function () {
    $html = $this->withHeader('Accept-Language', 'en')->get('/')->getContent();

    expect($html)->toContain('<meta name="description"')
        ->toContain('property="og:title"')->toContain('property="og:image"')
        ->toContain('rel="icon"')->toContain('rel="manifest"');

    // Only same-origin assets: no CDN, no external font, script, image or tracker.
    preg_match_all('/(?:src|href)="(https?:\/\/[^"]+)"/', $html, $m);
    // The one exception is a plain link (not a loaded resource) to the open source code.
    $repository = (string) config('app.repository_url');
    foreach ($m[1] as $url) {
        if ($repository !== '' && str_starts_with($url, $repository)) {
            expect($html)->toContain('href="'.$url.'"');

            continue;
        }
        expect(str_starts_with($url, url('/')))->toBeTrue("external resource: {$url}");
    }
    expect(file_exists(public_path('og-image.png')))->toBeTrue();
});

it('redirects logged-in users to their dashboard', function () {
    $user = User::factory()->create();
    workspaceFor($user);

    $this->actingAs($user)->get('/')->assertRedirect(route('app'));
});

it('renders the privacy policy and the terms in both languages', function () {
    foreach (['fr', 'en'] as $locale) {
        $this->flushSession();
        $this->withHeader('Accept-Language', $locale)->get(route('privacy'))->assertOk()->assertSee(__('legal.privacy.title', [], $locale));
        $this->flushSession();
        $this->withHeader('Accept-Language', $locale)->get(route('terms'))->assertOk()->assertSee(__('legal.terms.title', [], $locale));
    }
});

it('has every landing and legal key in both languages', function () {
    foreach (['landing', 'legal'] as $file) {
        $en = Arr::dot(require lang_path("en/{$file}.php"));
        $fr = Arr::dot(require lang_path("fr/{$file}.php"));
        expect(array_keys($fr))->toEqualCanonicalizing(array_keys($en));
    }
});
