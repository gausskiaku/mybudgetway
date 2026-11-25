<?php

use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Livewire\QuickAdd;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\AutoPayService;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

/*
| Round 4, owner feedback (add a line, catalogue, change from a date, archive,
| automatic payment, savings, forms, per page, icons). Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Ines', 'locale' => 'fr']);
    $this->ws = workspaceFor($this->owner, ['type' => 'personal', 'start_month' => '2026-11-01']);
});

it('adds an expense line with its amount in one step, repeating every month', function () {
    $this->actingAs($this->owner)->get(route('workspace.planning', $this->ws))
        ->assertSee('data-testid="add-line-button"', false)->assertSee('+ Ajouter un poste')->assertSee('data-testid="empty-month"', false);

    $this->post(route('workspace.planning.lines.store', $this->ws), [
        'type' => 'expense', 'name' => 'Assurance auto', 'icon' => 'car', 'color' => Category::COLORS[2], 'essential' => '1',
        'amount' => '95,50', 'scope' => 'recurring', 'month' => '2026-11',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $cat = Category::query()->where('name', 'Assurance auto')->sole();
    expect($cat->is_essential)->toBeTrue();
    $r = engineFor($this->ws, '2026-11-25', '2028-10');
    expect($r->month('2026-11')->categories[(string) $cat->id]->planned)->toBe('95.50')
        ->and($r->month('2028-10')->categories[(string) $cat->id]->planned)->toBe('95.50');

    // Same name again: reused, not duplicated.
    $this->post(route('workspace.planning.lines.store', $this->ws), ['type' => 'expense', 'name' => 'assurance auto', 'amount' => '', 'scope' => 'month', 'month' => '2026-11']);
    expect(Category::query()->where('name', 'like', 'Assurance auto')->count())->toBe(1);
});

it('adds income, savings and month-only lines from the same sheet', function () {
    $this->actingAs($this->owner);
    $this->post(route('workspace.planning.lines.store', $this->ws), ['type' => 'income', 'name' => 'Remboursement', 'amount' => '300', 'scope' => 'month', 'month' => '2026-12']);
    $this->post(route('workspace.planning.lines.store', $this->ws), ['type' => 'savings', 'name' => 'Vacances', 'amount' => '100', 'scope' => 'recurring', 'month' => '2026-11']);

    $r = engineFor($this->ws, '2026-11-25', '2027-03');
    expect($r->month('2026-12')->plannedIncome)->toBe('300.00')
        ->and($r->month('2027-01')->plannedIncome)->toBe('0.00')
        ->and($r->month('2027-02')->plannedSavings)->toBe('100.00')
        ->and($r->month('2027-02')->plannedExpenses)->toBe('0.00');   // savings are not spending
});

it('builds a plan from the catalogue: ticked lines, inline rename, amounts, custom lines, no duplicates', function () {
    $this->actingAs($this->owner)->get(route('workspace.planning.catalogue', $this->ws))->assertOk()
        ->assertSee('Loyer ou hypothèque')->assertSee('Fonds d’urgence', false)->assertSee('Imprévus');

    $payload = ['month' => '2026-11', 'items' => [
        'rent' => ['on' => '1', 'name' => 'Loyer ou hypothèque', 'amount' => '1200'],
        'internet' => ['on' => '1', 'name' => 'Fibre maison', 'amount' => '60'],
        'property_tax' => ['on' => '1', 'name' => 'Taxes foncières', 'amount' => '2400'],
        'emergency_fund' => ['on' => '1', 'name' => 'Fonds d’urgence', 'amount' => '150'],
        'coffee' => ['name' => 'Cafés et collations', 'amount' => '20'],               // not ticked
    ], 'custom' => [['name' => 'Cours de piano', 'amount' => '80']]];
    $this->post(route('workspace.planning.catalogue.store', $this->ws), $payload)->assertRedirect();

    expect(Category::query()->where('system_key', 'rent')->exists())->toBeTrue()
        ->and(Category::query()->where('name', 'Fibre maison')->whereNull('system_key')->exists())->toBeTrue()
        ->and(Category::query()->where('name', 'Cafés et collations')->exists())->toBeFalse()
        ->and(Goal::query()->where('type', 'emergency')->count())->toBe(1)
        ->and(RecurringRule::query()->where('frequency', 'annual')->count())->toBe(1);
    $r = engineFor($this->ws, '2026-11-25', '2027-06');
    expect($r->month('2027-01')->plannedExpenses)->toBe('1340.00')   // 1200 + 60 + 80
        ->and($r->month('2027-01')->plannedSavings)->toBe('150.00');

    // Sending it again creates nothing new.
    $before = Category::query()->count();
    $this->post(route('workspace.planning.catalogue.store', $this->ws), $payload);
    expect(Category::query()->count())->toBe($before);
});

it('changes an income amount from a month (raise): earlier months keep their amount', function () {
    $salary = makeIncomeSource($this->ws, 'Salaire');
    $rule = makeFor($this->ws, RecurringRule::class, ['kind' => 'income', 'income_source_id' => $salary->id, 'amount' => '2800', 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => '2026-11-25']);
    app(RecurringGenerator::class)->generate($rule);

    $this->actingAs($this->owner)->post(route('workspace.planning.change-from', $this->ws), [
        'target_type' => 'income_source', 'target' => $salary->public_id, 'month' => '2027-03', 'amount' => '2950',
    ])->assertSessionHasNoErrors();

    $r = engineFor($this->ws, '2026-11-25', '2028-06');
    expect($r->month('2027-02')->plannedIncome)->toBe('2800.00')
        ->and($r->month('2027-03')->plannedIncome)->toBe('2950.00')
        ->and($r->month('2028-06')->plannedIncome)->toBe('2950.00');
    expect(str_replace(["\u{202F}", "\u{00A0}"], ' ', $this->get(route('workspace.recurring', $this->ws))->getContent()))->toContain('2 950,00');
});

it('changes a manually planned expense from a month (rent increase)', function () {
    $rent = makeCategory($this->ws, 'Loyer');
    foreach (['2026-11', '2026-12', '2027-01'] as $m) {
        planLine($this->ws, $rent, $m, '900');
    }
    $this->actingAs($this->owner)->post(route('workspace.planning.change-from', $this->ws), ['target_type' => 'category', 'target' => $rent->public_id, 'month' => '2027-01', 'amount' => '950']);

    $r = engineFor($this->ws, '2026-11-25', '2027-12');
    expect($r->month('2026-12')->plannedExpenses)->toBe('900.00')
        ->and($r->month('2027-01')->plannedExpenses)->toBe('950.00')
        ->and($r->month('2027-12')->plannedExpenses)->toBe('950.00');
});

it('archives an income from a month and deletes only what was never received', function () {
    $this->actingAs($this->owner);
    $this->post(route('workspace.income.store', $this->ws), ['name' => 'Pige', 'frequency' => 'monthly'])->assertSessionHasErrorsIn('newIncome', ['amount', 'anchor_date']);
    $this->post(route('workspace.income.store', $this->ws), ['name' => 'Salaire', 'frequency' => 'monthly', 'amount' => '2800', 'anchor_date' => '2026-11-25'])->assertSessionHasNoErrors();
    $salary = IncomeSource::query()->where('name', 'Salaire')->sole();

    $this->post(route('workspace.income.archive', [$this->ws, $salary]), ['month' => '2027-02'])->assertSessionHasNoErrors();
    $r = engineFor($this->ws, '2026-11-25', '2027-06');
    expect($r->month('2027-01')->plannedIncome)->toBe('2800.00')->and($r->month('2027-02')->plannedIncome)->toBe('0.00');
    $this->get(route('workspace.planning', [$this->ws, 'month' => '2027-03']))->assertDontSee('Salaire');
    $this->get(route('workspace.planning', [$this->ws, 'month' => '2027-01']))->assertSee('Salaire');

    earn($this->ws, '2800', '2026-11-25', PlanEntry::query()->where('income_source_id', $salary->id)->orderBy('month')->first());
    $this->delete(route('workspace.income.destroy', [$this->ws, $salary]))->assertSessionHasErrors('income');
    $other = makeIncomeSource($this->ws, 'Bonus');
    $this->delete(route('workspace.income.destroy', [$this->ws, $other]))->assertSessionHasNoErrors();
    expect(IncomeSource::query()->whereKey($other->id)->exists())->toBeFalse();

    $food = makeCategory($this->ws, 'Food');
    spend($this->ws, $food, '10', '2026-11-20');
    $this->delete(route('workspace.categories.destroy', [$this->ws, $food]))->assertSessionHasErrors('category');
    $empty = makeCategory($this->ws, 'Unused');
    $this->delete(route('workspace.categories.destroy', [$this->ws, $empty]))->assertSessionHasNoErrors();
});

it('records automatic payments once, on their date, labelled auto', function () {
    $rent = makeCategory($this->ws, 'Loyer');
    $this->actingAs($this->owner)->post(route('workspace.recurring.store', $this->ws), [
        'kind' => 'expense', 'target' => $rent->public_id, 'amount' => '900', 'frequency' => 'monthly', 'anchor_date' => '2026-12-01', 'auto_pay' => '1',
    ])->assertSessionHasNoErrors();

    expect(app(AutoPayService::class)->run(CarbonImmutable::parse('2026-11-30')))->toBe(0);
    expect(app(AutoPayService::class)->run(CarbonImmutable::parse('2026-12-01')))->toBe(1);
    expect(app(AutoPayService::class)->run(CarbonImmutable::parse('2026-12-02')))->toBe(0);   // idempotent
    $tx = Transaction::query()->sole();
    expect($tx->is_auto)->toBeTrue()->and($tx->amount)->toBe('900.00')->and($tx->occurred_on->toDateString())->toBe('2026-12-01');

    // Deleted by the person: not recreated.
    $tx->delete();
    app(AutoPayService::class)->run(CarbonImmutable::parse('2026-12-05'));
    expect(Transaction::query()->count())->toBe(0);

    $this->travelTo(CarbonImmutable::parse('2027-01-01 07:00:00'));
    $this->artisan('mybudgetway:autopay')->assertSuccessful();
    $this->get(route('workspace.transactions', $this->ws))->assertSee('data-testid="auto-badge"', false);
});

it('puts money aside from quick add and saves part of a one-off income', function () {
    $goal = makeGoal($this->ws, 'Vacances');
    $this->actingAs($this->owner);
    app(CurrentWorkspace::class)->set($this->ws);

    Livewire::test(QuickAdd::class, ['workspace' => $this->ws])
        ->call('setType', 'savings')->assertSee(__('planning.savings_explained'))
        ->set('amount', '50')->set('goal', $goal->public_id)->call('save')->assertHasNoErrors();
    expect(GoalMovement::query()->where('type', 'contribution')->sum('amount'))->toEqual(50)
        ->and(Transaction::query()->count())->toBe(0);   // not an expense

    Livewire::test(QuickAdd::class, ['workspace' => $this->ws])
        ->call('setType', 'income')->set('amount', '400')->set('description', 'Remboursement d’impôt')
        ->set('savePart', '150')->set('saveGoal', $goal->public_id)->call('save')->assertHasNoErrors();
    expect(Transaction::query()->sole()->amount)->toBe('400.00')
        ->and(GoalMovement::query()->where('type', 'contribution')->count())->toBe(2);
});

it('creates a record only once when a form is sent twice', function () {
    $household = workspaceFor($this->owner, ['start_month' => '2026-11-01']);
    $payload = ['name' => 'Nouvelle auto', 'target_amount' => '5000', '_idem' => 'b5c1e7a0-1111-4222-8333-944455556666'];
    $this->actingAs($this->owner)->post(route('workspace.goals.store', $household), $payload)->assertRedirect();
    $this->post(route('workspace.goals.store', $household), $payload)->assertRedirect()->assertSessionHas('toast', __('common.already_saved'));
    expect(Goal::query()->where('name', 'Nouvelle auto')->count())->toBe(1);

    // A new token is a new submission.
    $this->post(route('workspace.goals.store', $household), ['_idem' => 'c5c1e7a0-1111-4222-8333-944455556666'] + $payload);
    expect(Goal::query()->where('name', 'Nouvelle auto')->count())->toBe(2);
});

it('remembers the transactions page size and keeps icons small', function () {
    spend($this->ws, makeCategory($this->ws, 'Food'), '12', '2026-11-20');
    $this->actingAs($this->owner)->get(route('workspace.transactions', [$this->ws, 'per_page' => 25]))->assertSee('data-testid="per-page"', false);
    expect($this->owner->fresh()->tx_per_page)->toBe(25);
    $this->get(route('workspace.transactions', $this->ws))->assertSee('<option value="25" selected', false);

    // The current-space check in the switcher is a small icon; an icon without a size gets size-5.
    $html = $this->get(route('workspace.dashboard', $this->ws))->getContent();
    preg_match('/<svg[^>]*data-testid="current-space-check"[^>]*>/', $html, $m);
    expect($m[0] ?? '')->toContain('size-4');
    expect(Blade::render('<x-icon name="check" class="text-accent" />'))->toContain('size-5');
});
