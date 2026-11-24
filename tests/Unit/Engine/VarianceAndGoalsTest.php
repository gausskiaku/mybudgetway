<?php

use App\Modules\Engine\GoalMath;
use App\Modules\Engine\Input\ExpenseLine;
use App\Modules\Engine\Input\IncomeLine;
use App\Modules\Engine\Input\MonthInput;
use App\Modules\Engine\Input\SavingsLine;
use App\Modules\Engine\VarianceBreakdown;
use App\Modules\Engine\Warnings;

it('explains planned vs actual and the parts add up to the gap exactly', function () {
    $months = [
        '2027-01' => new MonthInput(
            incomeLines: [
                new IncomeLine('salary-a', '4000', IncomeLine::RECEIVED, '3850', '2027-01-15'),
                new IncomeLine('salary-b', '2500', IncomeLine::EXPECTED, '0', '2027-01-20'),   // delayed
            ],
            expenseLines: [
                'groceries' => new ExpenseLine('groceries', '900', '1100', 'Groceries'),          // −200
                'restaurants' => new ExpenseLine('restaurants', '300', '120', 'Restaurants'),    // +180
                'car' => new ExpenseLine('car', '0', '450', 'Car repair'),                       // −450 (unplanned)
            ],
            savingsLines: ['house' => new SavingsLine('house', '500', '300', 'House')],          // +200
            otherIncome: '40',
        ),
    ];
    $input = engineInput($months, '2027-01', '2027-01', '2027-02', '1000', '2027-02-05');

    $v = VarianceBreakdown::compute($input, '2027-01');

    // Income: −150 (3850 vs 4000) + 40 other = −110 ; delayed −2500
    expect($v['income_difference'])->toBe('-110.00')
        ->and($v['income_delayed'])->toBe('-2500.00')
        ->and($v['savings'])->toBe('200.00')
        ->and($v['adjustments'])->toBe('0.00')
        ->and($v['categories'][0])->toBe(['key' => 'car', 'label' => 'Car repair', 'amount' => '-450.00'])
        ->and(array_column($v['categories'], 'key'))->toBe(['car', 'groceries', 'restaurants'])
        ->and($v['gap'])->toBe('-2880.00')
        ->and($v['check'])->toBe('0.00');
});

it('keeps the variance check at zero over several months', function () {
    $months = [
        '2027-01' => plannedMonth('3000', ['a' => ['1000', '1300']], ['g' => ['200', '0']], incomeStatus: IncomeLine::RECEIVED, actualIncome: '2900'),
        '2027-02' => plannedMonth('3000', ['a' => ['1000', '700'], 'b' => ['0', '99.99']], adjust: '15', incomeStatus: IncomeLine::RECEIVED, actualIncome: '3100'),
    ];
    $v = VarianceBreakdown::compute(engineInput($months, '2027-01', '2027-02', '2027-03'), '2027-02');

    expect($v['check'])->toBe('0.00');
});

it('estimates a goal completion date', function () {
    $g = GoalMath::summary('CAD', '10000', '2500', '400', '2027-01');

    // 7500 / 400 = 18.75 → 19 months, the 19th month starting with January 2027 is July 2028
    expect($g['remaining'])->toBe('7500.00')
        ->and($g['months_needed'])->toBe(19)
        ->and($g['eta_month'])->toBe('2028-07')
        ->and($g['progress_pct'])->toBe('25.00')
        ->and($g['reached'])->toBeFalse();
});

it('computes the monthly amount required for a target date (rounded up)', function () {
    $g = GoalMath::summary('CAD', '1000', '0', null, '2027-01', '2027-03');
    // 1000 / 3 = 333.333… → 333.34 so the target is met
    expect($g['required_monthly'])->toBe('333.34')->and($g['eta_month'])->toBeNull();
});

it('marks a goal as reached and caps progress at 100 %', function () {
    $g = GoalMath::summary('CAD', '1000', '1250', '100', '2027-05');
    expect($g['reached'])->toBeTrue()
        ->and($g['remaining'])->toBe('0.00')
        ->and($g['progress_pct'])->toBe('100.00')
        ->and($g['months_needed'])->toBe(0);
});

it('raises the overall warnings once with their amounts', function () {
    $r = runEngine([
        '2027-01' => plannedMonth('3000', ['rent' => ['2500', '0'], 'food' => ['800', '0']]),
        '2027-02' => plannedMonth('3000', ['rent' => ['2500', '0'], 'food' => ['800', '0']]),
    ], '2027-01', '2027-02', '2027-01', opening: '200');

    $codes = array_column(Warnings::for($r, '2027-01'), 'code');
    expect($codes)->toContain(Warnings::PLAN_OVER_INCOME)
        ->toContain(Warnings::PROJECTED_NEGATIVE)
        ->not->toContain(Warnings::FIRST_DEFICIT); // the deficit is already this month
});

it('warns about the first future deficit month', function () {
    $r = runEngine([
        '2027-01' => plannedMonth('3000', ['rent' => ['2000', '0']]),
        '2027-02' => plannedMonth('3000', ['rent' => ['3500', '0']]),
        '2027-03' => plannedMonth('3000', ['rent' => ['4000', '0']]),
    ], '2027-01', '2027-03', '2027-01');

    $first = collect(Warnings::for($r, '2027-01'))->firstWhere('code', Warnings::FIRST_DEFICIT);
    expect($first['params']['month'])->toBe('2027-03');
});
