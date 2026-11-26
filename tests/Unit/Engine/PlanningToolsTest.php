<?php

use App\Modules\Engine\DebtMath;
use App\Modules\Engine\NetWorth;
use App\Modules\Engine\Split;
use App\Modules\Engine\Support\M;

// ---- Household split: the four rules, cents always exact ----

it('splits half and half, the last cent to the last member', function () {
    $w = Split::weights(Split::EQUAL, ['a' => null, 'b' => null]);
    expect(Split::percentages($w))->toBe(['a' => '50.00', 'b' => '50.00'])
        ->and(Split::allocate('100.01', $w, 'CAD'))->toBe(['a' => '50.01', 'b' => '50.00']);
});

it('splits with typed percentages that must total 100', function () {
    expect(Split::percentagesValid(['a' => '40', 'b' => '60']))->toBeTrue()
        ->and(Split::percentagesValid(['a' => '40', 'b' => '50']))->toBeFalse()
        ->and(Split::percentagesValid(['a' => '40.5', 'b' => '59.5']))->toBeTrue();
    $w = Split::weights(Split::PERCENT, ['a' => '40', 'b' => '60']);
    expect(Split::allocate('1000.00', $w, 'CAD'))->toBe(['a' => '400.00', 'b' => '600.00'])
        ->and(Split::allocate('0.03', $w, 'CAD'))->toBe(['a' => '0.01', 'b' => '0.02']);
});

it('splits in proportion to incomes', function () {
    $w = Split::weights(Split::INCOME, ['a' => '5000.00', 'b' => '3000.00']);
    expect(Split::percentages($w))->toBe(['a' => '62.50', 'b' => '37.50'])
        ->and(Split::allocate('800.00', $w, 'CAD'))->toBe(['a' => '500.00', 'b' => '300.00']);
});

it('derives the percentages from fixed contributions (2300 / 1650)', function () {
    $w = Split::weights(Split::FIXED, ['him' => '2300.00', 'her' => '1650.00']);
    expect(Split::percentages($w))->toBe(['him' => '58.23', 'her' => '41.77'])
        ->and(Split::allocate('1000.00', $w, 'CAD'))->toBe(['him' => '582.28', 'her' => '417.72'])
        ->and(Split::allocate('3950.00', $w, 'CAD'))->toBe(['him' => '2300.00', 'her' => '1650.00']);
});

it('keeps the sum exact for awkward amounts and three members', function () {
    $w = Split::weights(Split::EQUAL, ['a' => null, 'b' => null, 'c' => null]);
    $shares = Split::allocate('100.00', $w, 'CAD');
    expect($shares)->toBe(['a' => '33.33', 'b' => '33.33', 'c' => '33.34'])
        ->and(Split::percentages($w))->toBe(['a' => '33.33', 'b' => '33.33', 'c' => '33.34']);
});

it('says who owes what, and settlements bring it back to zero', function () {
    $w = Split::weights(Split::EQUAL, ['noah' => null, 'ines' => null]);
    $b = Split::balances(['noah' => '340.00', 'ines' => '100.00'], $w, 'CAD');
    expect($b['shares'])->toBe(['noah' => '220.00', 'ines' => '220.00'])
        ->and($b['balances'])->toBe(['noah' => '120.00', 'ines' => '-120.00'])
        ->and($b['transfers'])->toBe([['from' => 'ines', 'to' => 'noah', 'amount' => '120.00']]);

    // Ines pays Noah 120: sent counts as paid (+), received (−).
    $after = Split::balances(['noah' => '340.00', 'ines' => '100.00'], $w, 'CAD', ['ines' => '120.00', 'noah' => '-120.00']);
    expect($after['balances'])->toBe(['noah' => '0.00', 'ines' => '0.00'])->and($after['transfers'])->toBe([]);
});

it('settles three members with the fewest transfers, totals zero', function () {
    $w = Split::weights(Split::EQUAL, ['a' => null, 'b' => null, 'c' => null]);
    $b = Split::balances(['a' => '300.00', 'b' => '0', 'c' => '0'], $w, 'CAD');
    expect($b['balances'])->toBe(['a' => '200.00', 'b' => '-100.00', 'c' => '-100.00'])
        ->and($b['transfers'])->toHaveCount(2)
        ->and(array_sum(array_map(fn ($t) => (float) $t['amount'], $b['transfers'])))->toEqual(200.0);
});

it('falls back to equal shares when nobody has a value', function () {
    expect(Split::weights(Split::FIXED, ['a' => null, 'b' => '0']))->toBe(['a' => '1', 'b' => '1']);
});

// ---- Debts: interest, amortization, strategies ----

it('amortizes a loan to the cent (1000 at 12 %, 100 a month)', function () {
    $a = DebtMath::amortize('1000.00', '12', '100.00', 12, 'CAD');
    expect($a['paid_off'])->toBeTrue()
        ->and($a['periods'])->toBe(11)
        ->and($a['payments'][0])->toBe(['amount' => '100.00', 'interest' => '10.00', 'principal' => '90.00', 'balance' => '910.00'])
        ->and($a['payments'][10]['amount'])->toBe('58.98')
        ->and($a['total_interest'])->toBe('58.98')
        ->and($a['total_paid'])->toBe('1058.98');
});

it('without interest, the last payment is what is left', function () {
    $a = DebtMath::amortize('1000.00', null, '300.00', 12, 'CAD');
    expect($a['periods'])->toBe(4)->and($a['payments'][3]['amount'])->toBe('100.00')->and($a['total_interest'])->toBe('0.00');
});

it('flags a payment that does not even cover the interest', function () {
    $a = DebtMath::amortize('1000.00', '24', '20.00', 12, 'CAD');
    expect($a['paid_off'])->toBeFalse()->and($a['periods'])->toBe(0);
});

it('computes daily interest on actual / 365', function () {
    expect(DebtMath::dailyInterest('1000.00', '10', 365, 'CAD'))->toBe('100.00')
        ->and(DebtMath::dailyInterest('1000.00', '10', 30, 'CAD'))->toBe('8.22')
        ->and(DebtMath::dailyInterest('1000.00', null, 30, 'CAD'))->toBe('0.00');
});

it('compares avalanche and snowball: avalanche never costs more interest', function () {
    $debts = [
        ['key' => 'card', 'label' => 'Card', 'balance' => '3000.00', 'rate' => '19.99', 'minimum' => '90.00'],
        ['key' => 'mum', 'label' => 'Mum', 'balance' => '500.00', 'rate' => null, 'minimum' => '50.00'],
        ['key' => 'car', 'label' => 'Car', 'balance' => '8000.00', 'rate' => '6.5', 'minimum' => '250.00'],
    ];
    $r = DebtMath::strategies($debts, '600.00', 'CAD');
    $av = $r['strategies']['avalanche'];
    $sn = $r['strategies']['snowball'];
    $min = $r['strategies']['minimum'];
    expect($r['minimums'])->toBe('390.00')
        ->and($av['order'])->toBe(['card', 'car', 'mum'])
        ->and($sn['order'])->toBe(['mum', 'card', 'car'])
        ->and($av['paid_off'])->toBeTrue()->and($sn['paid_off'])->toBeTrue()
        ->and(M::of($av['total_interest'], 'CAD')->isLessThanOrEqualTo(M::of($sn['total_interest'], 'CAD')))->toBeTrue()
        ->and($sn['payoff']['mum'])->toBeLessThan($av['payoff']['mum'])
        ->and($min['months'])->toBeGreaterThan($av['months'])
        // What is paid = balances + interest, to the cent.
        ->and(M::of($av['total_paid'], 'CAD')->isEqualTo(M::of('11500.00', 'CAD')->plus(M::of($av['total_interest'], 'CAD'))))->toBeTrue();
});

it('never uses a budget below the minimums, and gives the share of income', function () {
    $r = DebtMath::strategies([['key' => 'a', 'label' => 'A', 'balance' => '100.00', 'rate' => '0', 'minimum' => '50.00']], '10.00', 'CAD');
    expect($r['budget'])->toBe('50.00')->and($r['strategies']['avalanche']['months'])->toBe(2)
        ->and(DebtMath::incomeRatio('900.00', '5000.00', 'CAD'))->toBe('18.00')
        ->and(DebtMath::incomeRatio('900.00', '0', 'CAD'))->toBeNull();
});

// ---- Net worth ----

it('carries the last value of each asset and subtracts what is left to repay', function () {
    $values = ['house' => ['2027-01' => '300000.00'], 'bank' => ['2027-01' => '2000.00', '2027-03' => '2500.00']];
    $debts = [
        ['amount' => '1000.00', 'started_on' => '2027-02-10', 'payments' => [['date' => '2027-03-05', 'principal' => '300.00']], 'closed_on' => null],
        ['amount' => '500.00', 'started_on' => '2026-12-01', 'payments' => [], 'closed_on' => '2027-02-15'],
    ];
    $rows = NetWorth::months('2026-12', '2027-03', $values, $debts, 'CAD');
    expect($rows['2026-12'])->toMatchArray(['assets' => '0.00', 'liabilities' => '500.00', 'net' => '-500.00'])
        ->and($rows['2027-01'])->toMatchArray(['assets' => '302000.00', 'liabilities' => '500.00', 'net' => '301500.00'])
        ->and($rows['2027-02'])->toMatchArray(['assets' => '302000.00', 'liabilities' => '1000.00', 'net' => '301000.00'])
        ->and($rows['2027-03'])->toMatchArray(['assets' => '302500.00', 'liabilities' => '700.00', 'net' => '301800.00'])
        ->and($rows['2027-02']['by_asset']['bank'])->toBe('2000.00');
});
