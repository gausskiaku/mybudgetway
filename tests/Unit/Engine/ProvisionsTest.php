<?php

use App\Modules\Engine\FinancialEngine;
use App\Modules\Engine\Input\EngineInput;
use App\Modules\Engine\Input\ProvisionLine;
use App\Modules\Engine\VarianceBreakdown;

/*
| Round 5 #5: yearly bills are provisioned by the engine (one model, see
| docs/financial-engine.md). Invented amounts.
*/

function provisionInput(array $months, string $start, string $end, string $current, array $provisions): EngineInput
{
    return new EngineInput('EUR', '0', $start, $end, $current, $months, 80, 100, null, $provisions);
}

it('spreads a 1 200 bill due in October from April: 200 a month, reserve carried, bill paid from the reserve', function () {
    $months = [];
    foreach (['2027-04', '2027-05', '2027-06', '2027-07', '2027-08', '2027-09'] as $ym) {
        $months[$ym] = plannedMonth('2000');
    }
    $months['2027-10'] = plannedMonth('2000', ['insurance' => ['1200', '0']]);
    $input = provisionInput($months, '2027-04', '2027-10', '2027-03', ['insurance' => new ProvisionLine('insurance', '1200', 10, 'Insurance')]);
    $r = (new FinancialEngine)->run($input);

    // April–October = 7 months: 1200 / 7 = 171.43, then (1200 − reserve) / months left.
    $setAsides = array_map(fn ($m) => $m->provisionLines['insurance']['set_aside'], array_values($r->months));
    expect($setAsides)->toBe(['171.43', '171.43', '171.43', '171.43', '171.43', '171.43', '171.42']);
    expect($r->month('2027-09')->provisionLines['insurance']['reserve'])->toBe('1028.58');
    expect($r->month('2027-10')->provisionLines['insurance']['reserve'])->toBe('1200.00');

    // Each month the provision reduces the planned result…
    expect($r->month('2027-04')->plannedResult)->toBe('1828.57');
    // …and in October the bill is paid from the reserve: no drop at once.
    expect($r->month('2027-10')->provisionRelease)->toBe('1200.00')
        ->and($r->month('2027-10')->plannedResult)->toBe('1828.58');
    // Over the whole cycle the balance falls by exactly the bill.
    expect($r->month('2027-10')->plannedClosing)->toBe('12800.00');
});

it('starting mid-year spreads what is left over the remaining months, then 100 a month for the next cycle', function () {
    $months = [];
    foreach (['2027-08', '2027-09', '2027-10', '2027-11'] as $ym) {
        $months[$ym] = plannedMonth('1500');
    }
    $months['2027-10'] = plannedMonth('1500', ['insurance' => ['1200', '0']]);
    $input = provisionInput($months, '2027-08', '2027-11', '2027-07', ['insurance' => new ProvisionLine('insurance', '1200', 10)]);
    $r = (new FinancialEngine)->run($input);

    expect($r->month('2027-08')->provisionLines['insurance']['set_aside'])->toBe('400.00')
        ->and($r->month('2027-08')->provisionLines['insurance']['months_left'])->toBe(3)
        ->and($r->month('2027-10')->provisionRelease)->toBe('1200.00')
        // Next cycle: November → October 2028 = 12 months.
        ->and($r->month('2027-11')->provisionLines['insurance']['set_aside'])->toBe('100.00')
        ->and($r->month('2027-11')->provisionLines['insurance']['due'])->toBe('2028-10')
        ->and($r->month('2027-11')->plannedClosing)->toBe('4700.00');
});

it('keeps an unused reserve for the next cycle when the planned bill is lower', function () {
    $months = ['2027-09' => plannedMonth('1000'), '2027-10' => plannedMonth('1000', ['tax' => ['500', '0']]), '2027-11' => plannedMonth('1000')];
    $r = (new FinancialEngine)->run(provisionInput($months, '2027-09', '2027-11', '2027-08', ['tax' => new ProvisionLine('tax', '600', 10)]));

    expect($r->month('2027-10')->provisionRelease)->toBe('500.00');
    // 100 left in the reserve: (600 − 100) / 12 = 41.67 for the next cycle.
    expect($r->month('2027-11')->provisionLines['tax']['set_aside'])->toBe('41.67');
});

it('keeps the reserve in the projected balance (real money) and keeps the variance breakdown exact', function () {
    $months = [
        '2027-04' => plannedMonth('2000', ['food' => ['500', '450']], incomeStatus: 'received', actualIncome: '2000'),
        '2027-05' => plannedMonth('2000', ['food' => ['500', '0']]),
        '2027-06' => plannedMonth('2000', ['tax' => ['900', '0']]),
    ];
    $input = provisionInput($months, '2027-04', '2027-06', '2027-05', ['tax' => new ProvisionLine('tax', '900', 6)]);
    $r = (new FinancialEngine)->run($input);

    expect($r->month('2027-04')->plannedProvisions)->toBe('300.00')
        ->and($r->month('2027-05')->projectedResult)->toBe('1500.00'); // 2000 − 500, the 300 set aside are still in the account
    $v = VarianceBreakdown::compute($input, '2027-05', '2027-05-31');
    expect($v['check'])->toBe('0.00')->and($v['provisions'])->toBe('600.00');
});

it('changes nothing for a workspace without yearly bills', function () {
    $months = ['2027-01' => plannedMonth('1000', ['rent' => ['700', '0']])];
    $r = (new FinancialEngine)->run(provisionInput($months, '2027-01', '2027-01', '2026-12', []));
    expect($r->month('2027-01')->plannedResult)->toBe('300.00')->and($r->month('2027-01')->plannedProvisions)->toBe('0.00');
});

it('starts provisioning in the month the bill was set up, never retroactively', function () {
    $months = [];
    foreach (['2027-01', '2027-02', '2027-03', '2027-04'] as $ym) {
        $months[$ym] = plannedMonth('1000');
    }
    $r = (new FinancialEngine)->run(provisionInput($months, '2027-01', '2027-04', '2026-12', ['tax' => new ProvisionLine('tax', '600', 6, 'Tax', '2027-03')]));
    expect($r->month('2027-02')->plannedProvisions)->toBe('0.00')
        ->and($r->month('2027-02')->provisionLines)->toBe([])
        ->and($r->month('2027-03')->provisionLines['tax']['set_aside'])->toBe('150.00');   // Mar → Jun = 4 months
});
