<?php

use App\Modules\Identity\Models\User;
use App\Modules\Platform\Guide;
use Illuminate\Support\Facades\Route;

it('has every topic in both languages, with a title and a summary', function () {
    foreach (['fr', 'en'] as $locale) {
        $topics = collect(app(Guide::class)->groups($locale))->collapse();
        expect($topics)->toHaveCount(21);
        foreach ($topics as $key => $t) {
            $page = app(Guide::class)->topic($key, $locale);
            expect($t['title'])->not->toBe('', $key)->and($t['summary'])->not->toBe('', $key)
                ->and(strlen($page['html']))->toBeGreaterThan(200, $key)->and($page['html'])->toContain('<h2>');
        }
        // No forgotten file either.
        $files = array_map(fn ($f) => basename($f, '.md'), glob(resource_path("guide/{$locale}/*.md")));
        expect(array_diff($files, $topics->keys()->all()))->toBe([]);
    }
});

it('has the pictures named by the topics, in both languages', function () {
    $missing = [];
    foreach (['fr', 'en'] as $locale) {
        foreach (glob(resource_path("guide/{$locale}/*.md")) as $file) {
            preg_match_all('/\(img:([a-z-]+)\)/', file_get_contents($file), $m);
            foreach ($m[1] as $name) {
                if (! is_file(public_path("guide-images/{$locale}/{$name}.webp"))) {
                    $missing[] = "{$locale}/{$name}";
                }
            }
        }
    }
    expect($missing)->toBe([]);
});

it('names the buttons as they are written in the app', function () {
    // Words that are not app labels: what the topic insists on, phone menus, balances.
    $free = ['fr' => ['Prévu', 'Réel', 'Projeté', 'Avant votre tour', 'Après votre tour', 'au milieu', 'par mois', 'Sur l’écran d’accueil', 'Ajouter à l’écran d’accueil'],
        'en' => ['Planned', 'Actual', 'Projected', 'Before your turn', 'After your turn', 'on the middle', 'per month', 'Add to Home Screen', 'Add to Home screen']];
    foreach (['fr', 'en'] as $locale) {
        $labels = [];
        foreach (glob(lang_path("{$locale}/*.php")) as $file) {
            $values = require $file;
            array_walk_recursive($values, function ($v) use (&$labels) {
                $labels[] = $v;
            });
        }
        $text = mb_strtolower(implode("\n", $labels));
        foreach (glob(resource_path("guide/{$locale}/*.md")) as $file) {
            preg_match_all('/\*\*(.+?)\*\*/u', file_get_contents($file), $m);
            foreach (array_diff($m[1], $free[$locale]) as $label) {
                expect(str_contains($text, mb_strtolower($label)))->toBeTrue("{$locale}/".basename($file).": « {$label} » is not a label of the app");
            }
        }
    }
});

it('is public, in the visitor\'s language, and 404s on unknown topics', function () {
    $this->withHeader('Accept-Language', 'fr')->get('/guide')->assertOk()->assertSee('Guide d’utilisation')->assertSee('data-testid="guide-topic"', false);
    $this->get('/guide/planning')->assertOk()->assertSee('legal-md guide-md', false);
    $this->get('/guide/nope')->assertNotFound();
    $this->get('/guide/..%2fsecret')->assertNotFound();
});

it('hides the topics of switched-off features', function () {
    settings()->set('features.circles', false);
    expect(app(Guide::class)->topic('circles'))->toBeNull();
    $this->get('/guide/circles')->assertNotFound();
    $this->get('/guide')->assertOk()->assertDontSee('/guide/circles');
});

it('is easy to discover: menu, every page, help, home page, overview card', function () {
    $user = User::factory()->create();
    $ws = workspaceFor($user);
    $this->get('/')->assertOk()->assertSee(route('guide'));
    $html = $this->actingAs($user)->get(route('workspace.dashboard', $ws))->assertOk()->getContent();
    expect($html)->toContain('data-testid="guide-card"')->toContain('data-menu-item="guide"')->toContain('data-testid="nav-guide"')->toContain(route('guide.show', 'overview'));
    $this->get(route('workspace.goals', $ws))->assertSee(route('guide.show', 'goals'));
    $this->get(route('help'))->assertSee('data-testid="help-guide"', false);
    $this->get('/guide/goals')->assertOk()->assertSee(route('app'));
});

it('links every page to a topic that exists', function () {
    $topics = collect(app(Guide::class)->groups())->collapse()->keys()->all();
    foreach (Route::getRoutes() as $route) {
        $topic = Guide::forRoute((string) $route->getName());
        if ($topic !== null) {
            expect($topics)->toContain($topic);
        }
    }
    expect(Guide::forRoute('workspace.income'))->toBe('income')->and(Guide::forRoute('admin.users'))->toBeNull();
});

it('has no folder of public/ that hides a page of the app', function () {
    $first = collect(Route::getRoutes())->map(fn ($r) => explode('/', $r->uri())[0])->reject(fn ($s) => $s === '' || str_contains($s, '{'))->unique();
    foreach (glob(public_path('*'), GLOB_ONLYDIR) as $dir) {
        if (basename($dir) === 'storage') {
            continue; // Laravel's own link to the uploaded files: served on purpose
        }
        expect($first->contains(basename($dir)))->toBeFalse(basename($dir).'/ would be served instead of the page');
    }
});

it('explains the month-end closing in both languages, linked from the household and closing pages', function () {
    $this->withHeader('Accept-Language', 'fr')->get('/guide/closing')->assertOk()
        ->assertSee('La clôture du mois')->assertSee('Que faire du surplus ?')->assertSee('Partagé à parts égales')->assertSee('La famille doit 200 à Noah');
    app()->setLocale('en');
    $en = app(Guide::class)->topic('closing', 'en');
    expect($en['title'])->toBe('Month-end closing')->and($en['html'])->toContain('Shared in equal parts')->toContain('The family owes 200 to Noah')->toContain('/guide-images/en/closing.webp')->toContain('/guide-images/en/closing-surplus.webp');
    expect(Guide::forRoute('workspace.household.settlement'))->toBe('closing')->and(Guide::forRoute('workspace.household'))->toBe('household')
        ->and(app(Guide::class)->topic('household', 'fr')['html'])->toContain('/guide/closing');
});
