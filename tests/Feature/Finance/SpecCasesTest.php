<?php

use App\Modules\Identity\Models\User;

/*
| Spec section 25, cases that need the database (15, 16; 17, 19 and 20 are
| completed in the tracking, recurring and authorization test files).
*/

it('case 15: a personal workspace is isolated from every other workspace', function () {
    $alex = User::factory()->create();
    $sam = User::factory()->create();
    $alexPersonal = workspaceFor($alex, ['start_month' => '2027-01-01']);
    $samPersonal = workspaceFor($sam, ['start_month' => '2027-01-01']);

    $food = makeCategory($alexPersonal, 'Food');
    planLine($alexPersonal, $food, '2027-02', '400');
    spend($alexPersonal, $food, '123.45', '2027-02-03');

    $samFood = makeCategory($samPersonal, 'Food');
    spend($samPersonal, $samFood, '999.99', '2027-02-03');

    $a = engineFor($alexPersonal, '2027-03-01')->month('2027-02');
    $s = engineFor($samPersonal, '2027-03-01')->month('2027-02');

    expect($a->actualExpenses)->toBe('123.45')
        ->and($a->plannedExpenses)->toBe('400.00')
        ->and($s->actualExpenses)->toBe('999.99')
        ->and($s->plannedExpenses)->toBe('0.00');

    // Sam cannot open Alex's personal space at all.
    $this->actingAs($sam)->get(route('workspace.planning', $alexPersonal))->assertNotFound();
});

it('case 16: shared workspace figures combine every member and stay apart from personal spaces', function () {
    $alex = User::factory()->create();
    $sam = User::factory()->create();
    $household = workspaceFor($alex, ['start_month' => '2027-01-01', 'opening_balance' => '1500']);
    addMember($household, 'member', $sam);
    $samPersonal = workspaceFor($sam, ['start_month' => '2027-01-01']);

    $groceries = makeCategory($household, 'Groceries');
    $salary = makeIncomeSource($household);
    planLine($household, $groceries, '2027-02', '800');
    $income = planLine($household, $salary, '2027-02', '6000');
    earn($household, '6000', '2027-02-01', $income);

    spend($household, $groceries, '200', '2027-02-04', $alex);
    spend($household, $groceries, '150', '2027-02-11', $sam);
    spend($household, $groceries, '50', '2027-02-12'); // shared
    spend($samPersonal, makeCategory($samPersonal, 'Fun'), '75', '2027-02-12', $sam);

    $m = engineFor($household, '2027-03-01')->month('2027-02');
    expect($m->actualExpenses)->toBe('400.00')
        ->and($m->categories[(string) $groceries->id]->status)->toBe('normal')
        ->and($m->actualClosing)->toBe('7100.00');

    // Both members see the same shared numbers.
    $this->actingAs($sam)->get(route('workspace.planning', [$household, 'month' => '2027-02']))->assertOk()->assertSee('400.00');
});
