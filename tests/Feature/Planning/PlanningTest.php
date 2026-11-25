<?php

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\PlanRevision;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Shared\Tenancy\WorkspaceMismatchException;
use App\Modules\Workspaces\Models\WorkspaceMember;
use App\Modules\Workspaces\Services\WorkspaceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00:00'));
    $this->owner = User::factory()->create();
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01', 'opening_balance' => '0']);
    $this->groceries = makeCategory($this->ws, 'Groceries');
});

it('scenario D: changing the March grocery budget on March 15 updates every figure, not the transactions', function () {
    planLine($this->ws, $this->groceries, '2027-03', '900');
    $salary = makeIncomeSource($this->ws);
    $income = planLine($this->ws, $salary, '2027-03', '5000');
    earn($this->ws, '5000', '2027-03-01', $income);
    $tx = spend($this->ws, $this->groceries, '450.00', '2027-03-10');

    $before = engineFor($this->ws, '2027-03-15')->month('2027-03');
    expect($before->plannedExpenses)->toBe('900.00')->and($before->projectedClosing)->toBe('4100.00');

    $this->actingAs($this->owner)->put(route('workspace.planning.line', $this->ws), [
        'target_type' => 'category', 'target' => $this->groceries->public_id,
        'month' => '2027-03', 'amount' => '1000', 'scope' => 'month',
    ])->assertSessionHasNoErrors();

    $after = engineFor($this->ws, '2027-03-15')->month('2027-03');
    expect($after->plannedExpenses)->toBe('1000.00')
        ->and($after->categories[(string) $this->groceries->id]->remaining)->toBe('550.00')
        ->and($after->projectedClosing)->toBe('4000.00')
        ->and($after->actualClosing)->toBe($before->actualClosing)
        ->and($tx->fresh()->amount)->toBe('450.00');

    // Revision logged: 900 → 1000, source manual, by the owner.
    $rev = PlanRevision::query()->withoutGlobalScopes()->latest('id')->first();
    expect($rev->old_amount)->toBe('900.00')->and($rev->new_amount)->toBe('1000.00')
        ->and($rev->source)->toBe('manual')->and($rev->changed_by)->toBe($this->owner->id);

    // The monthly page shows the new plan and the original plan.
    $this->actingAs($this->owner)->get(route('workspace.planning', [$this->ws, 'month' => '2027-03']))
        ->assertOk()->assertSee('Groceries');
});

it('applies a change to this month and the following months', function () {
    $service = app(PlanningService::class);
    $service->setLineTotal($this->ws, $this->groceries, CarbonImmutable::parse('2027-01-01'), '800', PlanningService::SCOPE_YEAR);
    $service->setLineTotal($this->ws, $this->groceries, CarbonImmutable::parse('2027-06-01'), '950', PlanningService::SCOPE_FORWARD);

    $r = engineFor($this->ws, '2027-03-15', '2027-12');
    expect($r->month('2027-05')->plannedExpenses)->toBe('800.00')
        ->and($r->month('2027-06')->plannedExpenses)->toBe('950.00')
        ->and($r->month('2027-12')->plannedExpenses)->toBe('950.00');
});

it('supports irregular monthly amounts (no division by twelve)', function () {
    $insurance = makeCategory($this->ws, 'Car insurance');
    planLine($this->ws, $insurance, '2027-03', '1200');

    $r = engineFor($this->ws, '2027-03-15', '2027-04');
    expect($r->month('2027-02')->plannedExpenses)->toBe('0.00')
        ->and($r->month('2027-03')->plannedExpenses)->toBe('1200.00')
        ->and($r->month('2027-04')->plannedExpenses)->toBe('0.00');
});

it('accepts sums like 12+8+30 as a planned amount', function () {
    $this->actingAs($this->owner)->put(route('workspace.planning.line', $this->ws), [
        'target_type' => 'category', 'target' => $this->groceries->public_id,
        'month' => '2027-03', 'amount' => '12+8+30', 'scope' => 'month',
    ])->assertSessionHasNoErrors();

    expect(engineFor($this->ws, '2027-03-15')->month('2027-03')->plannedExpenses)->toBe('50.00');
});

it('rejects invalid amounts and months before the start of the space', function () {
    $this->actingAs($this->owner)->put(route('workspace.planning.line', $this->ws), [
        'target_type' => 'category', 'target' => $this->groceries->public_id,
        'month' => '2027-03', 'amount' => '12,5,3', 'scope' => 'month',
    ])->assertSessionHasErrors('amount');

    $this->actingAs($this->owner)->put(route('workspace.planning.line', $this->ws), [
        'target_type' => 'category', 'target' => $this->groceries->public_id,
        'month' => '2026-12', 'amount' => '10', 'scope' => 'month',
    ])->assertSessionHasErrors('month');
});

it('copies a month and a year', function () {
    $salary = makeIncomeSource($this->ws);
    planLine($this->ws, $this->groceries, '2027-01', '700');
    planLine($this->ws, $salary, '2027-01', '4000');

    $this->actingAs($this->owner)->post(route('workspace.planning.copy-month', $this->ws), ['from' => '2027-01', 'to' => '2027-02'])
        ->assertSessionHasNoErrors();

    $r = engineFor($this->ws, '2027-03-15');
    expect($r->month('2027-02')->plannedExpenses)->toBe('700.00')
        ->and($r->month('2027-02')->plannedIncome)->toBe('4000.00');

    $this->actingAs($this->owner)->post(route('workspace.planning.copy-year', $this->ws), ['year' => 2028])->assertSessionHasNoErrors();
    $r = engineFor($this->ws, '2027-03-15', '2028-12');
    expect($r->month('2028-01')->plannedExpenses)->toBe('700.00')
        ->and($r->month('2028-02')->plannedIncome)->toBe('4000.00')
        ->and(PlanRevision::query()->withoutGlobalScopes()->where('source', 'copy')->count())->toBeGreaterThan(0);
});

it('saves only the changed cells of the annual grid', function () {
    $salary = makeIncomeSource($this->ws);

    $this->actingAs($this->owner)->put(route('workspace.planning.annual', $this->ws), [
        'cells' => [
            'a' => ['type' => 'category', 'target' => $this->groceries->public_id, 'month' => '2027-04', 'amount' => '650,50'],
            'b' => ['type' => 'income_source', 'target' => $salary->public_id, 'month' => '2027-04', 'amount' => '4200'],
        ],
    ])->assertSessionHasNoErrors();

    $m = engineFor($this->ws, '2027-03-15')->month('2027-04');
    expect($m->plannedExpenses)->toBe('650.50')->and($m->plannedIncome)->toBe('4200.00');
});

it('shows the same numbers in the monthly and annual views', function () {
    planLine($this->ws, $this->groceries, '2027-03', '640.25');

    $this->actingAs($this->owner)->get(route('workspace.planning', [$this->ws, 'view' => 'monthly', 'month' => '2027-03']))
        ->assertOk()->assertSee('640.25');
    $this->actingAs($this->owner)->get(route('workspace.planning', [$this->ws, 'view' => 'annual', 'year' => 2027]))
        ->assertOk()->assertSee('640.25');
});

it('derives the original plan from the revision log', function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-20'));
    planLine($this->ws, $this->groceries, '2027-03', '900');

    $this->travelTo(CarbonImmutable::parse('2027-03-15'));
    planLine($this->ws, $this->groceries, '2027-03', '1000');

    $original = app(PlanningService::class)->originalAmount($this->ws, PlanEntry::lineKey('expense', $this->groceries->id, null, null), CarbonImmutable::parse('2027-03-01'));
    expect($original)->toBe('900.00');
});

it('keeps plan revisions append-only', function () {
    planLine($this->ws, $this->groceries, '2027-03', '900');
    $rev = PlanRevision::query()->withoutGlobalScopes()->first();

    expect(fn () => $rev->update(['new_amount' => '1']))->toThrow(LogicException::class);
});

it('cannot plan a recurring line below its recurring amounts', function () {
    $rule = makeFor($this->ws, RecurringRule::class, [
        'kind' => 'expense', 'category_id' => $this->groceries->id, 'amount' => '100.00',
        'frequency' => 'weekly', 'interval' => 1, 'anchor_date' => '2027-03-01',
    ]);
    app(RecurringGenerator::class)->generate($rule, CarbonImmutable::parse('2027-03-31'));

    // 5 Mondays in March 2027 → 500 of recurring spending planned.
    expect(engineFor($this->ws, '2027-03-15')->month('2027-03')->plannedExpenses)->toBe('500.00');

    expect(fn () => planLine($this->ws, $this->groceries, '2027-03', '300'))
        ->toThrow(ValidationException::class);

    planLine($this->ws, $this->groceries, '2027-03', '650');
    expect(engineFor($this->ws, '2027-03-15')->month('2027-03')->plannedExpenses)->toBe('650.00');
});

it('records balance adjustments in every chain and closes a month', function () {
    $this->actingAs($this->owner)->post(route('workspace.planning.adjustments.store', $this->ws), [
        'month' => '2027-02', 'amount' => '-120.40', 'reason' => 'Bank fee correction',
    ])->assertSessionHasNoErrors();

    $r = engineFor($this->ws, '2027-03-15');
    expect($r->month('2027-02')->plannedClosing)->toBe('-120.40')
        ->and($r->month('2027-02')->actualClosing)->toBe('-120.40');

    // The reason is encrypted at rest.
    $raw = DB::table('balance_adjustments')->value('reason');
    expect($raw)->not->toContain('Bank fee');

    planLine($this->ws, $this->groceries, '2027-03', '900');
    spend($this->ws, $this->groceries, '100', '2027-03-02');
    expect(engineFor($this->ws, '2027-03-15')->month('2027-03')->projectedClosing)->toBe('-1020.40');

    $this->actingAs($this->owner)->post(route('workspace.planning.close', $this->ws), ['month' => '2027-03', 'confirm_early' => '1'])->assertSessionHasNoErrors(); // finding 28: current month
    expect(engineFor($this->ws, '2027-03-15')->month('2027-03')->projectedClosing)->toBe('-220.40');

    $this->actingAs($this->owner)->post(route('workspace.planning.close', $this->ws), ['month' => '2027-05'])->assertSessionHasErrors('month');
});

it('lets members edit the plan only when the workspace allows it', function () {
    $member = addMember($this->ws, WorkspaceMember::MEMBER);
    $payload = ['target_type' => 'category', 'target' => $this->groceries->public_id, 'month' => '2027-03', 'amount' => '10', 'scope' => 'month'];

    $this->actingAs($member)->put(route('workspace.planning.line', $this->ws), $payload)->assertSessionHasNoErrors();

    $this->ws->update(['members_can_edit_plan' => false]);
    $this->actingAs($member)->put(route('workspace.planning.line', $this->ws), $payload)->assertForbidden();
    $this->actingAs($member)->post(route('workspace.categories.store', $this->ws), ['name' => 'X', 'kind' => 'expense', 'icon' => 'cart', 'color' => Category::COLORS[0]])->assertForbidden();
    $this->actingAs($member)->get(route('workspace.planning', $this->ws))->assertOk();
});

it('manages categories with subcategories rolling up to the parent', function () {
    $this->actingAs($this->owner)->post(route('workspace.categories.store', $this->ws), [
        'name' => 'Organic shop', 'kind' => 'expense', 'parent' => $this->groceries->public_id,
        'icon' => 'cart', 'color' => Category::COLORS[1],
    ])->assertSessionHasNoErrors();

    $sub = Category::query()->withoutGlobalScopes()->where('name', 'Organic shop')->sole();
    expect($sub->parent_id)->toBe($this->groceries->id);

    planLine($this->ws, $this->groceries, '2027-03', '500');
    spend($this->ws, $sub, '120', '2027-03-05');
    spend($this->ws, $this->groceries, '30', '2027-03-06');

    $c = engineFor($this->ws, '2027-03-15')->month('2027-03')->categories[(string) $this->groceries->id];
    expect($c->actual)->toBe('150.00')->and($c->remaining)->toBe('350.00');

    $this->actingAs($this->owner)->put(route('workspace.categories.update', [$this->ws, $this->groceries]), [
        'name' => 'Food', 'icon' => 'cart', 'color' => Category::COLORS[0],
    ])->assertSessionHasNoErrors();
    // Renaming keeps the history (ids, not labels).
    expect(engineFor($this->ws, '2027-03-15')->month('2027-03')->categories[(string) $this->groceries->id]->label)->toBe('Food');

    $this->actingAs($this->owner)->post(route('workspace.categories.archive', [$this->ws, $this->groceries]));
    expect($this->groceries->fresh()->archived_at)->not->toBeNull();
});

it('creates default categories in the owner language for a new space', function () {
    $user = User::factory()->create(['locale' => 'fr']);
    $ws = app(WorkspaceService::class)->create($user, ['name' => 'Maison', 'type' => 'household']);

    $names = Category::query()->withoutGlobalScopes()->where('workspace_id', $ws->id)->pluck('name');
    expect($names)->toContain('Épicerie')->toContain('Réserve pour imprévus')->toHaveCount(15);
});

it('isolates financial models with the BelongsToWorkspace trait', function () {
    $other = User::factory()->create();
    $otherWs = workspaceFor($other);
    $foreign = makeCategory($otherWs, 'Foreign category');

    actingInWorkspace($this->ws);

    // Global scope: the other workspace's rows are invisible.
    expect(Category::query()->pluck('name')->all())->toBe(['Groceries'])
        ->and(Category::query()->find($foreign->id))->toBeNull();

    // Creating fills the current workspace.
    $c = Category::create(['name' => 'Auto-filled', 'kind' => 'expense', 'icon' => 'cart', 'color' => Category::COLORS[0]]);
    expect($c->workspace_id)->toBe($this->ws->id);

    // Saving a row of another workspace is refused.
    $foreignLoaded = Category::query()->withoutGlobalScopes()->find($foreign->id);
    $foreignLoaded->name = 'Hijacked';
    expect(fn () => $foreignLoaded->save())->toThrow(WorkspaceMismatchException::class);
    expect(fn () => $foreignLoaded->delete())->toThrow(WorkspaceMismatchException::class);
    expect($foreign->fresh()->name)->toBe('Foreign category');
});

it('returns 404 when a category of another space is used in a URL or a form', function () {
    $other = User::factory()->create();
    $otherWs = workspaceFor($other);
    $foreign = makeCategory($otherWs, 'Foreign category');

    $this->actingAs($this->owner)->put(route('workspace.categories.update', [$this->ws, $foreign]), ['name' => 'X', 'icon' => 'cart', 'color' => Category::COLORS[0]])->assertNotFound();
    $this->actingAs($this->owner)->put(route('workspace.planning.line', $this->ws), [
        'target_type' => 'category', 'target' => $foreign->public_id, 'month' => '2027-03', 'amount' => '10', 'scope' => 'month',
    ])->assertNotFound();

    expect(PlanEntry::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('renders the planning pages', function () {
    makeIncomeSource($this->ws);
    foreach (['workspace.planning', 'workspace.categories', 'workspace.income', 'workspace.planning.history'] as $route) {
        $this->actingAs($this->owner)->get(route($route, $this->ws))->assertOk();
    }
    $this->actingAs($this->owner)->get(route('workspace.planning', [$this->ws, 'view' => 'annual']))->assertOk();
});
