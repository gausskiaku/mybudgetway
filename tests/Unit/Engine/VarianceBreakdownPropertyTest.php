<?php

use App\Modules\Engine\Input\ExpenseLine;
use App\Modules\Engine\Input\IncomeLine;
use App\Modules\Engine\Input\MonthInput;
use App\Modules\Engine\Input\SavingsLine;
use App\Modules\Engine\Support\M;
use App\Modules\Engine\VarianceBreakdown;
use Brick\Math\BigDecimal;

/*
| Round 3, finding 4: the "why" breakdown adds up exactly to the gap, and so
| does the displayed list (top items + "other differences").
*/

function randomAmount(int $max): string
{
    return number_format(mt_rand(0, $max * 100) / 100, 2, '.', '');
}

function randomMonth(int $categories): MonthInput
{
    $income = [];
    foreach (range(1, mt_rand(0, 3)) as $i) {
        $status = [IncomeLine::EXPECTED, IncomeLine::RECEIVED, IncomeLine::CANCELLED][mt_rand(0, 2)];
        $income[] = new IncomeLine('inc'.$i, randomAmount(4000), $status, $status === IncomeLine::EXPECTED && mt_rand(0, 1) ? '0' : randomAmount(4000), mt_rand(0, 1) ? '2026-0'.mt_rand(1, 9).'-1'.mt_rand(0, 9) : null);
    }
    $expense = [];
    foreach (range(1, $categories) as $c) {
        if (mt_rand(0, 4)) {
            $expense['c'.$c] = new ExpenseLine('c'.$c, randomAmount(900), randomAmount(1100), 'Cat '.$c);
        }
    }
    $savings = mt_rand(0, 1) ? ['s1' => new SavingsLine('s1', randomAmount(300), randomAmount(300), 'Savings')] : [];

    return new MonthInput($income, $expense, $savings, mt_rand(0, 3) ? '0' : randomAmount(200), mt_rand(0, 3) ? '0' : '-'.randomAmount(150), (bool) mt_rand(0, 1));
}

it('finding 4: the breakdown parts always add up exactly to the gap (random data)', function () {
    mt_srand(20261125);
    for ($run = 0; $run < 150; $run++) {
        $months = [];
        foreach (['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06'] as $ym) {
            $months[$ym] = randomMonth(mt_rand(1, 12));
        }
        $input = engineInput($months, '2026-01', '2026-06', '2026-0'.mt_rand(1, 6), randomAmount(3000), '2026-0'.mt_rand(1, 6).'-15');
        $to = '2026-0'.mt_rand(1, 6);
        $v = VarianceBreakdown::compute($input, $to);

        $sum = BigDecimal::of($v['income_difference'])->plus($v['income_delayed'])->plus($v['savings']);
        foreach ($v['categories'] as $c) {
            $sum = $sum->plus($c['amount']);
        }
        expect($v['check'])->toBe('0.00', "run {$run}")
            ->and((string) $sum->toScale(2))->toBe($v['gap'], "run {$run}");

        // The displayed list (top 4 + other) adds up exactly too.
        $shown = M::zero('CAD');
        foreach (VarianceBreakdown::displayItems($v, 'CAD') as $item) {
            $shown = $shown->plus(M::of($item['amount'], 'CAD'));
        }
        expect($shown->isEqualTo(M::of($v['gap'], 'CAD')))->toBeTrue("display run {$run}");
    }
});

it('finding 4: shows an "other differences" line when more categories differ than shown', function () {
    $months = ['2026-01' => plannedMonth('2800', ['a' => ['900', '1000'], 'b' => ['150', '0'], 'c' => ['80', '0'], 'd' => ['69.50', '0'], 'e' => ['50', '10'], 'f' => ['30', '0']], incomeStatus: IncomeLine::RECEIVED, actualIncome: '2600')];
    $v = VarianceBreakdown::compute(engineInput($months, '2026-01', '2026-01', '2026-01', '0', '2026-01-31'), '2026-01');
    $items = VarianceBreakdown::displayItems($v, 'CAD');

    expect(collect($items)->pluck('type')->last())->toBe('other')
        ->and(collect($items)->where('type', 'other')->first()['amount'])->toBe('70.00'); // 40 + 30
});
