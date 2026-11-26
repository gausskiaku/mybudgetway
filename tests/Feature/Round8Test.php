<?php

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Services\DefaultCategories;
use App\Modules\Shared\Tenancy\CurrentWorkspace;

beforeEach(function () {
    $this->owner = User::factory()->create(['locale' => 'en']);
    $this->ws = workspaceFor($this->owner, ['start_month' => now()->startOfMonth()->toDateString()]);
    app(CurrentWorkspace::class)->set($this->ws);
    if (Category::query()->count() === 0) {
        app(DefaultCategories::class)->createFor($this->ws->id, 'en');
    }
    $this->cat = fn (string $key) => Category::query()->where('system_key', $key)->first();
});

it('archives the categories left at 0 during set-up and renames the ones the person changed', function () {
    $housing = ($this->cat)('housing');
    $transport = ($this->cat)('transportation');
    $travel = ($this->cat)('travel');
    $clothing = ($this->cat)('clothing');

    $this->actingAs($this->owner)->post(route('workspace.onboarding.store', $this->ws), [
        'income_frequency' => 'biweekly',
        'spend' => [$housing->public_id => '1200', $transport->public_id => '150', $travel->public_id => '0', $clothing->public_id => ''],
        'names' => [$housing->public_id => $housing->name, $transport->public_id => 'Gas'],
    ])->assertSessionHasNoErrors();

    expect($housing->fresh()->archived_at)->toBeNull()
        ->and($housing->fresh()->system_key)->toBe('housing')
        ->and($transport->fresh()->name)->toBe('Gas')
        ->and($transport->fresh()->archived_at)->toBeNull()
        ->and($travel->fresh()->archived_at)->not->toBeNull()
        ->and($clothing->fresh()->archived_at)->not->toBeNull();
});

it('archives nothing when no expense was entered', function () {
    $travel = ($this->cat)('travel');
    $this->actingAs($this->owner)->post(route('workspace.onboarding.store', $this->ws), [
        'income_frequency' => 'monthly',
        'spend' => [$travel->public_id => ''],
    ])->assertSessionHasNoErrors();

    expect(Category::query()->whereNotNull('archived_at')->count())->toBe(0);
});

it('lets the name of each category be changed on the set-up page and from the categories list', function () {
    $this->actingAs($this->owner)->get(route('workspace.onboarding', $this->ws))
        ->assertOk()->assertSee('name="names['.($this->cat)('children')->public_id.']"', false);

    $children = ($this->cat)('children');
    $this->put(route('workspace.categories.update', [$this->ws, $children]), ['name' => 'Noah', 'icon' => 'child', 'color' => '#C678DD'])->assertSessionHasNoErrors();
    expect($children->fresh()->name)->toBe('Noah');
    $this->get(route('workspace.categories', $this->ws))->assertOk()->assertSee('Noah')->assertSee('data-testid="category-item"', false);
});
