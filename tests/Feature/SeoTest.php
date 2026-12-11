<?php

use App\Modules\Identity\Models\User;

// The live site's default language is French (APP_LOCALE=fr); phpunit.xml uses English.
beforeEach(fn () => config(['app.default_locale' => 'fr']));

it('gives each language of a public page its own address (hreflang)', function () {
    $fr = $this->withHeader('Accept-Language', 'fr')->get('/')->assertOk()->getContent();
    expect($fr)->toContain('<html lang="fr"')
        ->toContain('<link rel="canonical" href="'.url('/').'">')
        ->toContain('hreflang="en" href="'.url('/').'?lang=en"')
        ->toContain('hreflang="x-default" href="'.url('/').'"')
        ->toContain('application/ld+json');

    $this->flushSession();
    $en = $this->get('/?lang=en')->assertOk()->getContent();
    expect($en)->toContain('<html lang="en"')
        ->toContain('Your money. Your plans. Your way.')
        ->toContain('<link rel="canonical" href="'.url('/').'?lang=en">');
});

it('lets the language switch win over a ?lang= address', function () {
    $this->get('/?lang=en')->assertOk();
    $this->from(url('/').'?lang=en')->post(route('locale.switch', 'fr'))->assertRedirect(url('/'));
    $this->get('/')->assertSee('Votre argent. Vos plans. À votre façon.');
});

it('serves a sitemap with every public page in both languages', function () {
    $response = $this->get('/sitemap.xml')->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/xml');

    $xml = $response->getContent();
    expect($xml)->toStartWith('<?xml')
        ->toContain('<loc>'.url('/').'</loc>')
        ->toContain('<loc>'.route('guide').'?lang=en</loc>')
        ->toContain('<loc>'.route('guide.show', 'start').'</loc>')
        ->toContain('<loc>'.route('privacy').'</loc>')
        ->not->toContain('/app<')->not->toContain('/login');
    expect(simplexml_load_string($xml))->not->toBeFalse();
});

it('keeps login and app pages out of search results', function () {
    expect($this->get(route('login'))->getContent())->toContain('<meta name="robots" content="noindex');

    $user = User::factory()->create();
    workspaceFor($user);
    $this->actingAs($user)->get(route('settings'))->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('points robots.txt to the sitemap', function () {
    expect(file_get_contents(public_path('robots.txt')))->toContain('Sitemap: ')->toContain('/sitemap.xml');
});
