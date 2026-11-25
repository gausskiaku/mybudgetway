<?php

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\Category;

/*
| Visual icon and colour pickers (no technical codes shown) in "+ Ajouter un
| poste" and in the category form.
*/

it('shows real icons and colour swatches with translated names, not codes', function () {
    $owner = User::factory()->create(['locale' => 'fr']);
    $ws = workspaceFor($owner, ['start_month' => '2026-11-01']);
    $this->travelTo(now()->setDate(2026, 11, 25));

    foreach ([route('workspace.planning', $ws), route('workspace.categories', $ws)] as $url) {
        $html = $this->actingAs($owner)->get($url)->assertOk()->getContent();
        expect($html)->toContain('data-testid="icon-picker"')->toContain('data-testid="color-picker"')
            ->toContain('aria-label="Portefeuille"')        // icon "wallet", translated
            ->toContain('aria-label="Vert"')                // colour #39B982, translated
            ->not->toContain('<option value="wallet">')->not->toContain('<option value="#39B982">')
            ->toContain('size-11');                          // 44 px touch targets
    }
});

it('saves the chosen icon and colour', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner, ['start_month' => '2026-11-01']);
    $this->actingAs($owner)->post(route('workspace.planning.lines.store', $ws), [
        'type' => 'expense', 'name' => 'Vet', 'icon' => 'paw', 'color' => '#C678DD', 'scope' => 'month', 'month' => now()->format('Y-m'),
    ])->assertSessionHasNoErrors();
    $c = Category::query()->where('name', 'Vet')->sole();
    expect($c->icon)->toBe('paw')->and($c->color)->toBe('#C678DD');
});
