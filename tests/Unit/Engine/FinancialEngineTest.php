<?php

use App\Modules\Engine\CategoryStatus;
use App\Modules\Engine\FinancialEngine;
use App\Modules\Engine\Input\ExpenseLine;
use App\Modules\Engine\Input\IncomeLine;
use App\Modules\Engine\Input\MonthInput;
use Brick\Math\Exception\RoundingNecessaryException;

/*
| Spec section 25: automated tests 1–14 and 18 (pure engine), plus the
| acceptance scenarios E, F and G. Cases 15–17, 19 and 20 need the
| database and live in tests/Feature/Finance.
*/

// Scenario E (spec 10.3): the exact table, run for both chains.
it('scenario E: computes the cumulative deficit table for the planned chain', function () {
    $months = [
        '2027-01' => plannedMonth('8000', ['general' => ['9000', '0']]),
        '2027-02' => plannedMonth('8000', ['general' => ['8500', '0']]),
        '2027-03' => plannedMonth('8000', ['general' => ['7000', '0']]),
        '2027-04' => plannedMonth('8500', ['general' => ['7000', '0']]),
        '2027-05' => plannedMonth('8500', ['general' => ['7500', '0']]),
    ];
    $r = runEngine($months, '2027-01', '2027-05', '2026-12');

    expect(array_map(fn ($m) => [$m->plannedResult, $m->plannedClosing], array_values($r->months)))->toBe([
        ['-1000.00', '-1000.00'],
        ['-500.00', '-1500.00'],
        ['1000.00', '-500.00'],
        ['1500.00', '1000.00'],
        ['1000.00', '2000.00'],
    ]);
});

it('scenario E: computes the same table for the actual chain', function () {
    $months = [
        '2027-01' => realisedMonth('8000', '9000'),
        '2027-02' => realisedMonth('8000', '8500'),
        '2027-03' => realisedMonth('8000', '7000'),
        '2027-04' => realisedMonth('8500', '7000'),
    ];
    $r = runEngine($months, '2027-01', '2027-04', '2027-05');

    expect(array_map(fn ($m) => [$m->actualResult, $m->actualClosing], array_values($r->months)))->toBe([
        ['-1000.00', '-1000.00'],
        ['-500.00', '-1500.00'],
        ['1000.00', '-500.00'],
        ['1500.00', '1000.00'],
    ]);
    // Past months: the projection equals reality.
    expect($r->month('2027-04')->projectedClosing)->toBe('1000.00');
});

// 1
it('case 1: positive monthly balance', function () {
    $r = runEngine(['2027-01' => realisedMonth('5000', '4200')], '2027-01', '2027-01', '2027-02');
    expect($r->month('2027-01')->actualResult)->toBe('800.00')
        ->and($r->month('2027-01')->actualClosing)->toBe('800.00');
});

// 2
it('case 2: negative monthly balance', function () {
    $r = runEngine(['2027-01' => realisedMonth('5000', '5300.55')], '2027-01', '2027-01', '2027-02');
    expect($r->month('2027-01')->actualResult)->toBe('-300.55')
        ->and($r->month('2027-01')->actualClosing)->toBe('-300.55');
});

// 3
it('case 3: carries a deficit forward', function () {
    $r = runEngine([
        '2027-01' => realisedMonth('3000', '3400'),
        '2027-02' => realisedMonth('3000', '3000'),
    ], '2027-01', '2027-02', '2027-03');

    expect($r->month('2027-02')->actualOpening)->toBe('-400.00')
        ->and($r->month('2027-02')->actualClosing)->toBe('-400.00');
});

// 4
it('case 4: carries a surplus forward', function () {
    $r = runEngine([
        '2027-01' => realisedMonth('3000', '2500'),
        '2027-02' => realisedMonth('3000', '2900'),
    ], '2027-01', '2027-02', '2027-03');

    expect($r->month('2027-02')->actualOpening)->toBe('500.00')
        ->and($r->month('2027-02')->actualClosing)->toBe('600.00');
});

// 5
it('case 5: recovers from a deficit', function () {
    $r = runEngine([
        '2027-01' => realisedMonth('3000', '3600'),
        '2027-02' => realisedMonth('3000', '2700'),
        '2027-03' => realisedMonth('3000', '2600'),
    ], '2027-01', '2027-03', '2027-04');

    expect($r->month('2027-02')->actualClosing)->toBe('-300.00')
        ->and($r->month('2027-03')->actualClosing)->toBe('100.00');
});

// 6
it('case 6: starts from the opening balance in every chain', function () {
    $r = runEngine(['2027-01' => plannedMonth('2000', ['rent' => ['1500', '1500']], incomeStatus: IncomeLine::RECEIVED, actualIncome: '2000')],
        '2027-01', '2027-01', '2027-02', opening: '-250.75');

    $m = $r->month('2027-01');
    expect($m->plannedOpening)->toBe('-250.75')
        ->and($m->actualOpening)->toBe('-250.75')
        ->and($m->projectedOpening)->toBe('-250.75')
        ->and($m->plannedClosing)->toBe('249.25')
        ->and($m->actualClosing)->toBe('249.25');
});

// 7
it('case 7: carries the December balance into January (no yearly reset)', function () {
    $months = [];
    foreach (['2026-11', '2026-12', '2027-01', '2027-02'] as $ym) {
        $months[$ym] = realisedMonth('4000', '3900');
    }
    $r = runEngine($months, '2026-11', '2027-02', '2027-03', opening: '1000');

    expect($r->month('2026-12')->actualClosing)->toBe('1200.00')
        ->and($r->month('2027-01')->actualOpening)->toBe('1200.00')
        ->and($r->month('2027-02')->actualClosing)->toBe('1400.00');

    $y2027 = $r->totals('2027-01', '2027-12');
    expect($y2027['actualOpening'])->toBe('1200.00');
});

// 8 + Scenario F
it('case 8 / scenario F: actual uses the received amount, plan keeps the expected amount', function () {
    $jan = new MonthInput(incomeLines: [new IncomeLine('salary', '4000', IncomeLine::RECEIVED, '3850')]);
    $r = runEngine(['2027-01' => $jan], '2027-01', '2027-01', '2027-02');

    $m = $r->month('2027-01');
    expect($m->plannedIncome)->toBe('4000.00')
        ->and($m->actualIncome)->toBe('3850.00')
        ->and($m->plannedClosing)->toBe('4000.00')
        ->and($m->actualClosing)->toBe('3850.00');
});

// 9
it('case 9: recomputes later balances when a historical transaction changes', function () {
    $before = runEngine([
        '2027-01' => realisedMonth('3000', '2800'),
        '2027-02' => realisedMonth('3000', '3000'),
        '2027-03' => realisedMonth('3000', '3000'),
    ], '2027-01', '2027-03', '2027-04');

    // A January expense corrected from 2800 to 2950.
    $after = runEngine([
        '2027-01' => realisedMonth('3000', '2950'),
        '2027-02' => realisedMonth('3000', '3000'),
        '2027-03' => realisedMonth('3000', '3000'),
    ], '2027-01', '2027-03', '2027-04');

    expect($before->month('2027-03')->actualClosing)->toBe('200.00')
        ->and($after->month('2027-03')->actualClosing)->toBe('50.00')
        ->and($after->month('2027-02')->actualOpening)->toBe('50.00');
});

// 10
it('case 10: projects future months from the plan, starting from the current projection', function () {
    $r = runEngine([
        '2027-01' => realisedMonth('3000', '3200'),                                   // past: −200
        '2027-02' => plannedMonth('3000', ['food' => ['1000', '400'], 'rent' => ['1500', '1500']]), // current
        '2027-03' => plannedMonth('3000', ['food' => ['1000', '0'], 'rent' => ['1500', '0']]),
        '2027-04' => plannedMonth('3000', ['food' => ['1000', '0'], 'rent' => ['1500', '0']]),
    ], '2027-01', '2027-04', '2027-02');

    // Current month: AC(Jan) −200 + (0 received + 3000 still expected) − (1000 + 1500) = 300
    expect($r->month('2027-02')->period)->toBe('current')
        ->and($r->month('2027-02')->stillExpectedIncome)->toBe('3000.00')
        ->and($r->month('2027-02')->projectedClosing)->toBe('300.00')
        ->and($r->month('2027-03')->projectedClosing)->toBe('800.00')
        ->and($r->month('2027-04')->projectedClosing)->toBe('1300.00');
});

it('counts overspending in full in the current month projection', function () {
    $r = runEngine([
        '2027-02' => plannedMonth('3000', ['food' => ['1000', '1200']], incomeStatus: IncomeLine::RECEIVED, actualIncome: '3000'),
    ], '2027-02', '2027-02', '2027-02');

    // max(1000, 1200) = 1200 → 3000 − 1200
    expect($r->month('2027-02')->projectedClosing)->toBe('1800.00');
});

it('uses actual figures only for a closed current month', function () {
    $r = runEngine([
        '2027-02' => plannedMonth('3000', ['food' => ['1000', '600']], incomeStatus: IncomeLine::RECEIVED, actualIncome: '3000', closed: true),
        '2027-03' => plannedMonth('3000', ['food' => ['1000', '0']]),
    ], '2027-02', '2027-03', '2027-02');

    expect($r->month('2027-02')->projectedClosing)->toBe('2400.00')
        ->and($r->month('2027-03')->projectedClosing)->toBe('4400.00');
});

it('ignores cancelled income in the projection', function () {
    $r = runEngine([
        '2027-02' => plannedMonth('3000', [], incomeStatus: IncomeLine::CANCELLED),
    ], '2027-02', '2027-02', '2027-02');

    expect($r->month('2027-02')->stillExpectedIncome)->toBe('0.00')
        ->and($r->month('2027-02')->projectedClosing)->toBe('0.00')
        ->and($r->month('2027-02')->plannedClosing)->toBe('3000.00');
});

// 11 (Scenario D at engine level)
it('case 11: a monthly budget change updates the plan and the projection, not the actuals', function () {
    $base = [
        '2027-03' => plannedMonth('5000', ['groceries' => ['900', '450']], incomeStatus: IncomeLine::RECEIVED, actualIncome: '5000'),
        '2027-04' => plannedMonth('5000', ['groceries' => ['900', '0']]),
    ];
    $before = runEngine($base, '2027-03', '2027-04', '2027-03');

    $base['2027-03'] = plannedMonth('5000', ['groceries' => ['1000', '450']], incomeStatus: IncomeLine::RECEIVED, actualIncome: '5000');
    $after = runEngine($base, '2027-03', '2027-04', '2027-03');

    expect($after->month('2027-03')->plannedExpenses)->toBe('1000.00')
        ->and($after->month('2027-03')->categories['groceries']->remaining)->toBe('550.00')
        ->and($after->month('2027-03')->projectedClosing)->toBe('4000.00')
        ->and($before->month('2027-03')->projectedClosing)->toBe('4100.00')
        ->and($after->month('2027-03')->actualClosing)->toBe($before->month('2027-03')->actualClosing)
        ->and($after->month('2027-04')->projectedClosing)->toBe('8100.00');
});

// 12
it('case 12: aggregates a year from its months', function () {
    $months = [];
    foreach (range(1, 12) as $i) {
        $months[sprintf('2027-%02d', $i)] = realisedMonth('1000', $i === 6 ? '1500' : '900');
    }
    $r = runEngine($months, '2027-01', '2027-12', '2028-01');
    $t = $r->totals('2027-01', '2027-12');

    expect($t['plannedIncome'])->toBe('12000.00')
        ->and($t['actualExpenses'])->toBe('11400.00')
        ->and($t['actualResult'])->toBe('600.00')
        ->and($t['actualClosing'])->toBe('600.00')
        ->and($r->categoryTotals('2027-01', '2027-12')['general']->planned)->toBe('11400.00');
});

// 13 + 14 + Scenario G
it('case 13 / scenario G: warns at 80 %', function () {
    $r = runEngine(['2027-01' => plannedMonth('0', ['groceries' => ['1000', '800']])], '2027-01', '2027-01', '2027-01');
    $g = $r->month('2027-01')->categories['groceries'];

    expect($g->status)->toBe(CategoryStatus::WARNING)
        ->and($g->usedPct)->toBe('80.00')
        ->and($g->remaining)->toBe('200.00');
});

it('case 14 / scenario G: is complete at 100 % and exceeded above', function () {
    $r = runEngine(['2027-01' => plannedMonth('0', ['groceries' => ['1000', '1000']])], '2027-01', '2027-01', '2027-01');
    expect($r->month('2027-01')->categories['groceries']->status)->toBe(CategoryStatus::FULL);
    $r = runEngine(['2027-01' => plannedMonth('0', ['groceries' => ['1000', '1000.01']])], '2027-01', '2027-01', '2027-01');
    expect($r->month('2027-01')->categories['groceries']->status)->toBe(CategoryStatus::EXCEEDED);
});

it('applies the threshold boundaries exactly', function (string $actual, string $status) {
    expect(CategoryStatus::evaluate(FinancialEngine::money('1000', 'CAD'), FinancialEngine::money($actual, 'CAD')))->toBe($status);
})->with([
    ['0', CategoryStatus::NORMAL],
    ['799.99', CategoryStatus::NORMAL],
    ['800', CategoryStatus::WARNING],
    ['850', CategoryStatus::WARNING],
    ['999.99', CategoryStatus::WARNING],
    ['1000', CategoryStatus::FULL],
    ['1000.01', CategoryStatus::EXCEEDED],
    ['1200', CategoryStatus::EXCEEDED],
]);

it('flags spending without a plan as unplanned', function () {
    expect(CategoryStatus::evaluate(FinancialEngine::money('0', 'CAD'), FinancialEngine::money('12', 'CAD')))->toBe(CategoryStatus::UNPLANNED)
        ->and(CategoryStatus::evaluate(FinancialEngine::money('0', 'CAD'), FinancialEngine::money('0', 'CAD')))->toBe(CategoryStatus::NONE);
});

it('uses per-category threshold overrides', function () {
    $month = new MonthInput(expenseLines: [
        'fun' => new ExpenseLine('fun', '100', '60', 'Fun', warnPct: 50, exceedPct: 90),
    ]);
    $r = runEngine(['2027-01' => $month], '2027-01', '2027-01', '2027-01');
    expect($r->month('2027-01')->categories['fun']->status)->toBe(CategoryStatus::WARNING);
});

// 18
it('case 18: savings lower the balance but are not spending', function () {
    $r = runEngine([
        '2027-01' => plannedMonth('4000', ['rent' => ['1500', '1500']], ['house' => ['500', '500']], incomeStatus: IncomeLine::RECEIVED, actualIncome: '4000'),
    ], '2027-01', '2027-01', '2027-02');

    $m = $r->month('2027-01');
    expect($m->actualExpenses)->toBe('1500.00')
        ->and($m->actualSavings)->toBe('500.00')
        ->and($m->plannedSavings)->toBe('500.00')
        ->and($m->actualClosing)->toBe('2000.00')
        ->and($m->categories)->not->toHaveKey('house');
});

it('produces a valid row for months without any data', function () {
    $r = runEngine(['2027-01' => realisedMonth('1000', '800')], '2027-01', '2027-04', '2027-05', opening: '50');

    expect($r->months)->toHaveCount(4)
        ->and($r->month('2027-03')->actualOpening)->toBe('250.00')
        ->and($r->month('2027-03')->actualClosing)->toBe('250.00')
        ->and($r->month('2027-04')->plannedClosing)->toBe('250.00');
});

it('includes balance adjustments in every chain', function () {
    $r = runEngine([
        '2027-01' => plannedMonth('0', [], adjust: '-125.40'),
    ], '2027-01', '2027-02', '2027-01');

    expect($r->month('2027-01')->plannedClosing)->toBe('-125.40')
        ->and($r->month('2027-01')->actualClosing)->toBe('-125.40')
        ->and($r->month('2027-01')->projectedClosing)->toBe('-125.40')
        ->and($r->month('2027-02')->projectedClosing)->toBe('-125.40');
});

it('counts income received without a planned line', function () {
    $r = runEngine(['2027-01' => plannedMonth('0', [], otherIncome: '75.25')], '2027-01', '2027-01', '2027-02');
    expect($r->month('2027-01')->actualIncome)->toBe('75.25');
});

it('never uses floating point: sums of cents stay exact', function () {
    $lines = [];
    for ($i = 0; $i < 10; $i++) {
        $lines["c{$i}"] = ['0.10', '0.10'];
    }
    $r = runEngine(['2027-01' => plannedMonth('0.30', $lines, incomeStatus: IncomeLine::RECEIVED, actualIncome: '0.30')], '2027-01', '2027-01', '2027-02');

    expect($r->month('2027-01')->actualExpenses)->toBe('1.00')
        ->and($r->month('2027-01')->actualClosing)->toBe('-0.70');
});

it('rejects amounts with more than two decimals instead of rounding silently', function () {
    runEngine(['2027-01' => realisedMonth('10.005', '0')], '2027-01', '2027-01', '2027-02');
})->throws(RoundingNecessaryException::class);

it('finds the lowest projected point and the first deficit month', function () {
    $r = runEngine([
        '2027-01' => plannedMonth('1000', ['x' => ['1500', '0']]),
        '2027-02' => plannedMonth('1000', ['x' => ['1200', '0']]),
        '2027-03' => plannedMonth('1000', ['x' => ['500', '0']]),
    ], '2027-01', '2027-03', '2026-12', opening: '400');

    expect($r->lowestProjected())->toBe(['month' => '2027-02', 'amount' => '-300.00'])
        ->and($r->firstProjectedDeficit('2027-01'))->toBe('2027-01');
});
