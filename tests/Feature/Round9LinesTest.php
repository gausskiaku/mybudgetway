<?php

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\Category;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Workspaces\Models\WorkspaceMember;

beforeEach(function () {
    $this->owner = User::factory()->create(['locale' => 'en']);
    $this->ws = workspaceFor($this->owner, ['start_month' => now()->startOfMonth()->toDateString()]);
    app(CurrentWorkspace::class)->set($this->ws);
    Category::query()->delete();
    foreach (['Insurance', 'Car insurance', 'Rent', 'Food'] as $i => $name) {
        $this->{['a', 'b', 'c', 'd'][$i]} = makeCategory($this->ws, $name, ['sort' => $i + 1]);
    }
    $this->move = fn (Category $c, ?Category $parent, ?Category $before = null) => $this->actingAs($this->owner)->postJson(
        route('workspace.categories.move', [$this->ws, $c]), ['parent' => $parent?->public_id, 'before' => $before?->public_id]);
    $this->names = fn (?Category $parent = null) => Category::query()->where('parent_id', $parent?->id)->orderBy('sort')->get()->pluck('name')->all();
    $this->month = fn () => engineFor($this->ws, now()->toDateString())->month(now()->format('Y-m'));
});

it('reorders lines by drag and drop', function () {
    ($this->move)($this->d, null, $this->b)->assertOk();
    expect(($this->names)())->toBe(['Insurance', 'Food', 'Car insurance', 'Rent']);
    ($this->move)($this->a, null)->assertOk();
    expect(($this->names)())->toBe(['Food', 'Car insurance', 'Rent', 'Insurance']);
});

it('turns a line into a sub-line whose amounts roll up, and back', function () {
    $ym = now()->format('Y-m');
    planLine($this->ws, $this->a, $ym, '100.00');
    planLine($this->ws, $this->b, $ym, '250.00');
    spend($this->ws, $this->b, '200.00', now()->toDateString());

    ($this->move)($this->b, $this->a)->assertOk();
    $c = ($this->month)()->categories;
    expect($c[(string) $this->a->id]->planned)->toBe('350.00')
        ->and($c[(string) $this->a->id]->actual)->toBe('200.00')
        ->and($c)->not->toHaveKey((string) $this->b->id)
        ->and(($this->month)()->plannedExpenses)->toBe('350.00');

    $this->get(route('workspace.planning', $this->ws))->assertOk()->assertSee('data-testid="sub-line"', false)->assertSee('data-grip', false);

    ($this->move)($this->b, null, $this->c)->assertOk();
    $c = ($this->month)()->categories;
    expect($c[(string) $this->a->id]->planned)->toBe('100.00')->and($c[(string) $this->b->id]->planned)->toBe('250.00');
});

it('edits the total of a main line without counting its sub-lines twice', function () {
    $ym = now()->format('Y-m');
    planLine($this->ws, $this->a, $ym, '100.00');
    planLine($this->ws, $this->b, $ym, '250.00');
    ($this->move)($this->b, $this->a)->assertOk();

    $put = fn (Category $c, string $amount) => $this->actingAs($this->owner)->put(route('workspace.planning.line', $this->ws), [
        'target_type' => 'category', 'target' => $c->public_id, 'month' => $ym, 'amount' => $amount, 'scope' => 'month']);
    $put($this->a, '400')->assertSessionHasNoErrors();
    expect(($this->month)()->plannedExpenses)->toBe('400.00');
    $put($this->b, '300')->assertSessionHasNoErrors();
    expect(($this->month)()->plannedExpenses)->toBe('450.00');
    $put($this->a, '200')->assertSessionHasErrors('amount'); // below its sub-lines

    $next = now()->addMonthNoOverflow()->startOfMonth();
    planLine($this->ws, $this->b, $next->format('Y-m'), '300.00');
    $this->post(route('workspace.planning.change-from', $this->ws), ['target_type' => 'category', 'target' => $this->a->public_id, 'month' => $next->format('Y-m'), 'amount' => '500'])->assertSessionHasNoErrors();
    expect(engineFor($this->ws, now()->toDateString())->month($next->format('Y-m'))->plannedExpenses)->toBe('500.00');
});

it('keeps two levels: the sub-lines of a nested line follow it', function () {
    ($this->move)($this->b, $this->a)->assertOk();
    ($this->move)($this->c, $this->b)->assertStatus(422);
    ($this->move)($this->a, $this->d)->assertOk();
    expect($this->a->fresh()->parent_id)->toBe($this->d->id)->and($this->b->fresh()->parent_id)->toBe($this->d->id);
    ($this->move)($this->d, $this->d)->assertStatus(422);
});

it('refuses to nest a yearly bill or to nest under one', function () {
    $this->c->update(['annual_target' => '1200.00', 'due_month' => 6]);
    ($this->move)($this->c, $this->a)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'yearly bill'));
    ($this->move)($this->a, $this->c)->assertStatus(422);
});

it('is reserved to people who may edit the plan, inside their own space', function () {
    $other = User::factory()->create();
    $this->actingAs($other)->postJson(route('workspace.categories.move', [$this->ws, $this->b]), ['parent' => null])->assertNotFound();

    $otherWs = workspaceFor($other);
    $foreign = makeCategory($otherWs, 'Foreign');
    app(CurrentWorkspace::class)->set($this->ws);
    ($this->move)($this->b, $foreign)->assertNotFound();
    $this->actingAs($this->owner)->postJson(route('workspace.categories.move', [$this->ws, $foreign->public_id]), [])->assertNotFound();
});

it('keeps the sub-lines when their main line is deleted, and archives them with it', function () {
    ($this->move)($this->b, $this->a)->assertOk();
    $this->post(route('workspace.categories.archive', [$this->ws, $this->a]));
    expect($this->b->fresh()->archived_at)->not->toBeNull();
    $this->post(route('workspace.categories.restore', [$this->ws, $this->a]));
    expect($this->b->fresh()->archived_at)->toBeNull();
    $this->delete(route('workspace.categories.destroy', [$this->ws, $this->a]))->assertSessionHasNoErrors();
    expect($this->b->fresh()->parent_id)->toBeNull();
});

it('moves with the form of the sheet too, and shows the search', function () {
    makeCategory($this->ws, 'Phone', ['sort' => 9]);
    makeCategory($this->ws, 'Gifts', ['sort' => 10]);
    $this->actingAs($this->owner)->post(route('workspace.categories.move', [$this->ws, $this->b]), ['parent' => $this->a->public_id])->assertSessionHas('toast');
    expect($this->b->fresh()->parent_id)->toBe($this->a->id);
    $this->get(route('workspace.planning', $this->ws))->assertOk()->assertSee('data-testid="line-search"', false)->assertSee('data-testid="move-line"', false);
    $this->get(route('workspace.categories', $this->ws))->assertOk()->assertSee('Car insurance');
});
