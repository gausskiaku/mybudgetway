<?php

use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Livewire\QuickAdd;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\RecurringGenerator;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
| Round 5 #4 (quick add: first Save lost the amount) and #6 (reactivating an
| archived income asks from when and how much; archive and delete confirmed
| apart). Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Noah', 'locale' => 'fr']);
    $this->ws = workspaceFor($this->owner, ['type' => 'personal', 'start_month' => '2026-11-01']);
    $this->actingAs($this->owner);
    actingInWorkspace($this->ws);
});

it('#4 put aside: choose the goal, type the amount, the first Save works', function () {
    $goal = makeGoal($this->ws, 'Vacances');
    // The amount reaches the server with Save itself (the live update may not have been sent yet).
    Livewire::test(QuickAdd::class, ['workspace' => $this->ws])
        ->call('setType', 'savings')
        ->set('goal', $goal->public_id)
        ->call('save', ['amount' => '75,50'])
        ->assertHasNoErrors();
    expect(GoalMovement::query()->where('type', 'contribution')->sole()->amount)->toBe('75.50');
});

it('#4 the amount field is no longer synced with a debounced live update', function () {
    makeGoal($this->ws, 'Vacances');
    $html = Livewire::test(QuickAdd::class, ['workspace' => $this->ws])->html();
    expect($html)->not->toContain('wire:model.live.debounce.250ms="amount"')
        ->toContain('x-data="quickAddForm"');
    // The typed amount is read from the input and sent with Save (resources/js/offline/index.js).
    expect(file_get_contents(resource_path('js/offline/index.js')))->toContain("amount: form.querySelector('#qa_amount')?.value")->toContain('this.$wire.save(typed)');
});

it('#10 put aside hides the merchant and the payment method', function () {
    makeGoal($this->ws, 'Vacances');
    Livewire::test(QuickAdd::class, ['workspace' => $this->ws])
        ->assertSee(__('ledger.payment_method'))
        ->call('setType', 'savings')
        ->assertDontSee(__('ledger.payment_method'))->assertDontSeeHtml('id="qa_merchant"');
});

it('#6 reactivating an income asks the resume month and amount and plans it again', function () {
    $salary = makeIncomeSource($this->ws, 'Salaire');
    $rule = makeFor($this->ws, RecurringRule::class, ['kind' => 'income', 'income_source_id' => $salary->id, 'amount' => '2800', 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => '2026-11-25']);
    app(RecurringGenerator::class)->generate($rule);
    $this->post(route('workspace.income.archive', [$this->ws, $salary]), ['month' => '2026-12'])->assertSessionHasNoErrors();
    expect(engineFor($this->ws, '2026-11-25', '2027-03')->month('2027-02')->plannedIncome)->toBe('0.00');

    // The sheet is prefilled with the last amount and the first possible month.
    $this->get(route('workspace.income', $this->ws))->assertOk()
        ->assertSee('data-testid="restore-form"', false)->assertSee('value="2026-12"', false)->assertSee('value="2800,00"', false);

    // Month and amount are required.
    $this->post(route('workspace.income.restore', [$this->ws, $salary]), [])->assertSessionHasErrorsIn('restore_'.$salary->public_id, ['month', 'amount']);

    $this->post(route('workspace.income.restore', [$this->ws, $salary]), ['month' => '2027-02', 'amount' => '2 950'])->assertSessionHasNoErrors();
    $r = engineFor($this->ws, '2026-11-25', '2027-04');
    expect($salary->fresh()->active)->toBeTrue()->and($salary->fresh()->archived_from)->toBeNull()
        ->and($r->month('2027-01')->plannedIncome)->toBe('0.00')         // still archived in January
        ->and($r->month('2027-02')->plannedIncome)->toBe('2950.00')
        ->and($r->month('2027-04')->plannedIncome)->toBe('2950.00');
    expect(RecurringRule::query()->where('income_source_id', $salary->id)->orderByDesc('anchor_date')->first()->anchor_date->toDateString())->toBe('2027-02-25');
});

it('#6 archive and delete sit in "More", apart, each with a confirmation listing the consequences', function () {
    makeIncomeSource($this->ws, 'Prime');
    $html = $this->get(route('workspace.income', $this->ws))->assertOk()->getContent();
    expect($html)->toContain('data-testid="income-more"')->toContain('data-testid="archive-form"')->toContain('data-testid="delete-income-form"')
        ->toContain('Les mois précédents et les montants déjà reçus sont conservés.')
        ->toContain('Le revenu et tous ses montants prévus sont supprimés définitivement.')
        // No one-click archive next to Delete any more, no "active" box that reactivates silently.
        ->not->toContain('name="active"');
    $more = substr($html, strpos($html, 'data-testid="income-more"'), 2000);
    expect($more)->toContain('income-archive')->toContain('income-delete');
});
