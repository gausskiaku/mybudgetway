<?php

use App\Modules\Engine\Settlement;

/*
| Month-end settlement of a shared budget. Example used throughout:
| contributions 3 000 (Monsieur, "m") and 2 000 (Madame, "f"), budget 5 000,
| with a personal allowance of 400 and charity of 400 shared in equal parts.
*/

function couple(array $in = []): array
{
    return Settlement::close($in + [
        'members' => ['m', 'f'],
        'due' => ['m' => '3000.00', 'f' => '2000.00'],
        'equal_lines' => [
            ['key' => 'personal', 'label' => 'Montant personnel', 'amount' => '400.00'],
            ['key' => 'charity', 'label' => 'Contributions', 'amount' => '400.00'],
        ],
    ]);
}

function col(array $r, string $field): array
{
    return array_map(fn ($m) => $m[$field], $r['members']);
}

it('under budget: pays back the advance, the rest stays in the cash box with its keeper', function () {
    // Monsieur paid 2 800 + his 400 of equal parts = 3 200; Madame 1 200 + 400 = 1 600.
    $r = couple(['paid' => ['m' => '2800.00', 'f' => '1200.00'], 'keeper' => 'm']);

    expect(col($r, 'equal'))->toBe(['m' => '400.00', 'f' => '400.00'])
        ->and(col($r, 'position'))->toBe(['m' => '200.00', 'f' => '-400.00'])
        ->and($r['totals']['result'])->toBe('200.00')
        ->and(col($r, 'repaid'))->toBe(['m' => '200.00', 'f' => '0.00'])
        ->and(col($r, 'owed_after'))->toBe(['m' => '0.00', 'f' => '0.00'])
        ->and($r['cash_after'])->toBe('200.00')
        ->and($r['deficit_after'])->toBe('0.00')
        // Monsieur keeps the cash box: Madame hands him everything she holds.
        ->and($r['transfers'])->toBe([['from' => 'f', 'to' => 'm', 'amount' => '400.00']]);
});

it('under budget: the keeper decides who moves money', function () {
    $paid = ['m' => '2800.00', 'f' => '1200.00'];

    expect(couple(['paid' => $paid, 'keeper' => 'f'])['transfers'])->toBe([['from' => 'f', 'to' => 'm', 'amount' => '200.00']])
        ->and(couple(['paid' => $paid, 'keeper' => null])['transfers'])->toBe([
            ['from' => 'f', 'to' => 'm', 'amount' => '200.00'],
            ['from' => 'f', 'to' => Settlement::JOINT, 'amount' => '200.00'],
        ]);
});

it('exact budget: the plain "paid − contribution" result', function () {
    $r = couple(['paid' => ['m' => '2900.00', 'f' => '1300.00']]);

    expect(col($r, 'position'))->toBe(['m' => '300.00', 'f' => '-300.00'])
        ->and($r['cash_after'])->toBe('0.00')
        ->and($r['transfers'])->toBe([['from' => 'f', 'to' => 'm', 'amount' => '300.00']]);
});

it('over budget: the family owes each one what they advanced, carried over, nobody pays anybody', function () {
    $r = couple(['paid' => ['m' => '2800.00', 'f' => '1700.00']]);

    expect(col($r, 'position'))->toBe(['m' => '200.00', 'f' => '100.00'])
        ->and($r['totals']['result'])->toBe('-300.00')
        ->and(col($r, 'owed_after'))->toBe(['m' => '200.00', 'f' => '100.00'])
        ->and($r['deficit_after'])->toBe('300.00')
        ->and($r['cash_after'])->toBe('0.00')
        ->and($r['transfers'])->toBe([])
        ->and(col($r, 'catch_up_next'))->toBe(['m' => '0.00', 'f' => '0.00']); // normal mode: the family carries it
});

it('over budget with one partner under: what she holds pays him back first', function () {
    $r = couple(['paid' => ['m' => '3100.00', 'f' => '1500.00']]); // +500 and −100

    expect(col($r, 'repaid'))->toBe(['m' => '100.00', 'f' => '0.00'])
        ->and(col($r, 'owed_after'))->toBe(['m' => '400.00', 'f' => '0.00'])
        ->and($r['transfers'])->toBe([['from' => 'f', 'to' => 'm', 'amount' => '100.00']]);
});

it('a later surplus repays the carried deficit before filling the cash box', function () {
    $r = couple(['paid' => ['m' => '2450.00', 'f' => '1450.00'], 'owed_before' => ['m' => '200.00', 'f' => '100.00'], 'keeper' => 'm']);
    // Positions −150 / −150: a surplus of 300 that exactly repays the 300 owed.
    expect(col($r, 'credit'))->toBe(['m' => '50.00', 'f' => '-50.00'])
        ->and($r['deficit_after'])->toBe('0.00')
        ->and($r['cash_after'])->toBe('0.00')
        ->and($r['transfers'])->toBe([['from' => 'f', 'to' => 'm', 'amount' => '50.00']]);

    $r = couple(['paid' => ['m' => '2400.00', 'f' => '1400.00'], 'owed_before' => ['m' => '200.00', 'f' => '100.00'], 'keeper' => 'm']);
    expect($r['deficit_after'])->toBe('0.00')->and($r['cash_after'])->toBe('100.00');
});

it('a partial repayment is shared in proportion of what is owed, to the cent', function () {
    $r = Settlement::close([
        'members' => ['a', 'b', 'c'],
        'due' => ['a' => '100.00', 'b' => '100.00', 'c' => '100.00'],
        'paid' => ['a' => '100.00', 'b' => '100.00', 'c' => '0.00'],
        'owed_before' => ['a' => '200.00', 'b' => '100.00'],
    ]);
    // c holds 100 of family money for 300 owed: 66.67 to a, 33.33 to b.
    expect(col($r, 'repaid'))->toBe(['a' => '66.67', 'b' => '33.33', 'c' => '0.00'])
        ->and(col($r, 'owed_after'))->toBe(['a' => '133.33', 'b' => '66.67', 'c' => '0.00'])
        ->and($r['deficit_after'])->toBe('200.00');
});

it('the cash box pays back an advance', function () {
    $r = couple(['paid' => ['m' => '2600.00', 'f' => '1900.00'], 'cash_before' => '500.00', 'keeper' => 'm']);
    // Positions 0 / +300: the cash box (held by Monsieur) pays Madame 300.
    expect($r['cash_after'])->toBe('200.00')
        ->and($r['transfers'])->toBe([['from' => 'm', 'to' => 'f', 'amount' => '300.00']]);
});

it('a partner who paid nothing owes their whole contribution minus their equal parts', function () {
    $r = couple(['paid' => ['m' => '4200.00', 'f' => '0.00']]);

    expect(col($r, 'position'))->toBe(['m' => '1600.00', 'f' => '-1600.00'])
        ->and($r['transfers'])->toBe([['from' => 'f', 'to' => 'm', 'amount' => '1600.00']]);
});

it('a refund lowers what was paid, even below zero', function () {
    $r = couple(['paid' => ['m' => '-50.00', 'f' => '0.00'], 'keeper' => null]);

    expect(col($r, 'paid'))->toBe(['m' => '-50.00', 'f' => '0.00'])
        ->and(col($r, 'position'))->toBe(['m' => '-2650.00', 'f' => '-1600.00'])
        ->and($r['cash_after'])->toBe('4250.00');
});

it('splits equal parts to the cent, the odd cent to the first member', function () {
    $r = couple(['paid' => [], 'equal_lines' => [['key' => 'p', 'label' => 'P', 'amount' => '400.01']]]);
    expect(col($r, 'equal'))->toBe(['m' => '200.01', 'f' => '200.00'])
        ->and($r['equal_lines'][0]['shares'])->toBe(['m' => '200.01', 'f' => '200.00']);

    $r = Settlement::close(['members' => ['a', 'b', 'c'], 'due' => [], 'paid' => [], 'equal_lines' => [['key' => 'p', 'label' => 'P', 'amount' => '100.00']]]);
    expect(col($r, 'equal'))->toBe(['a' => '33.34', 'b' => '33.33', 'c' => '33.33']);
});

it('shares a cash withdrawal by percentages, 50/50 or 70/30, to the cent', function () {
    expect(Settlement::withdrawalShares('100.01', ['m' => '50', 'f' => '50']))->toBe(['m' => '50.01', 'f' => '50.00'])
        ->and(Settlement::withdrawalShares('100.00', ['m' => '70', 'f' => '30']))->toBe(['m' => '70.00', 'f' => '30.00'])
        ->and(Settlement::withdrawalShares('0.01', ['m' => '30', 'f' => '70']))->toBe(['m' => '0.00', 'f' => '0.01'])
        ->and(Settlement::withdrawalShares('10.00', ['a' => '33.33', 'b' => '33.33', 'c' => '33.34']))->toBe(['a' => '3.33', 'b' => '3.33', 'c' => '3.34']);

    expect(fn () => Settlement::withdrawalShares('100', ['m' => '60', 'f' => '30']))->toThrow(InvalidArgumentException::class);
    expect(fn () => Settlement::withdrawalShares('100', ['m' => '-10', 'f' => '110']))->toThrow(InvalidArgumentException::class);
    expect(fn () => Settlement::withdrawalShares('0', ['m' => '50', 'f' => '50']))->toThrow(InvalidArgumentException::class);
});

it('withdrawals made during the month come out of the cash box', function () {
    $r = couple(['paid' => ['m' => '2600.00', 'f' => '1600.00'], 'cash_before' => '300.00', 'withdrawals' => '100.00', 'keeper' => 'm']);

    expect($r['cash_after'])->toBe('200.00')->and($r['transfers'])->toBe([]);
    expect(fn () => couple(['paid' => [], 'cash_before' => '50.00', 'withdrawals' => '50.01']))->toThrow(InvalidArgumentException::class);
});

it('hands out part of the surplus at closing (a goal, a member), the rest stays in the cash box', function () {
    $r = couple([
        'paid' => ['m' => '2600.00', 'f' => '1200.00'], // surplus 400, all held: m 0, f 400
        'keeper' => 'm',
        'allocations' => [['to' => 'goal:7', 'amount' => '150.00', 'label' => 'Vacances'], ['to' => 'f', 'amount' => '100.00']],
    ]);

    expect($r['surplus'])->toBe('400.00')
        ->and($r['cash_after'])->toBe('150.00')
        ->and($r['transfers'])->toBe([
            ['from' => 'f', 'to' => 'm', 'amount' => '150.00'],
            ['from' => 'f', 'to' => 'goal:7', 'amount' => '150.00'],
        ]);

    expect(fn () => couple(['paid' => ['m' => '2600.00', 'f' => '1200.00'], 'allocations' => [['to' => 'f', 'amount' => '400.01']]]))->toThrow(InvalidArgumentException::class);
    expect(fn () => couple(['paid' => ['m' => '2600.00', 'f' => '1600.00'], 'allocations' => [['to' => 'nobody', 'amount' => '1.00']]]))->toThrow(InvalidArgumentException::class);
});

it('strict mode: the overspending is attributed to whoever overspent and added to their next contribution', function () {
    $r = couple(['paid' => ['m' => '2800.00', 'f' => '1700.00'], 'strict' => true]);
    expect(col($r, 'catch_up_next'))->toBe(['m' => '200.00', 'f' => '100.00'])
        ->and($r['deficit_after'])->toBe('300.00'); // still carried

    // He overspent 300, she spent 100 less: the 200 of overspending is his.
    $r = couple(['paid' => ['m' => '2900.00', 'f' => '1500.00'], 'strict' => true]);
    expect(col($r, 'catch_up_next'))->toBe(['m' => '200.00', 'f' => '0.00']);

    // The next month, the catch-up is part of what he owes.
    $r = couple(['paid' => ['m' => '2600.00', 'f' => '1600.00'], 'catch_up' => ['m' => '200.00'], 'owed_before' => ['m' => '300.00'], 'strict' => true]);
    expect(col($r, 'due'))->toBe(['m' => '3200.00', 'f' => '2000.00'])
        ->and(col($r, 'position'))->toBe(['m' => '-200.00', 'f' => '0.00'])
        ->and(col($r, 'owed_after'))->toBe(['m' => '100.00', 'f' => '0.00']);
});

it('refuses doubtful input instead of guessing', function (array $in) {
    expect(fn () => couple($in))->toThrow(InvalidArgumentException::class);
})->with([
    'three decimals' => [['paid' => ['m' => '10.005']]],
    'unknown member' => [['paid' => ['x' => '10.00']]],
    'keeper not a member' => [['paid' => [], 'keeper' => 'x']],
    'negative carried amount' => [['paid' => [], 'owed_before' => ['m' => '-1.00']]],
    'cash and deficit together' => [['paid' => [], 'owed_before' => ['m' => '1.00'], 'cash_before' => '1.00']],
    'negative equal line' => [['paid' => [], 'equal_lines' => [['key' => 'p', 'label' => 'P', 'amount' => '-1.00']]]],
]);

it('accepts trailing zeros beyond two decimals', function () {
    expect(Settlement::cents('10.500'))->toBe(1050)->and(Settlement::cents('0'))->toBe(0);
});

it('never loses or creates a cent (2 000 random months)', function () {
    mt_srand(20261205);
    for ($i = 0; $i < 2000; $i++) {
        $n = mt_rand(1, 5);
        $members = array_map(fn ($j) => "p{$j}", range(1, $n));
        $rand = fn (int $max) => Settlement::str(mt_rand(0, $max));
        $hasCash = mt_rand(0, 1) === 1;
        $in = [
            'members' => $members,
            'due' => array_combine($members, array_map(fn () => $rand(500000), $members)),
            'paid' => array_combine($members, array_map(fn () => Settlement::str(mt_rand(-5000, 600000)), $members)),
            'equal_lines' => [['key' => 'p', 'label' => 'P', 'amount' => $rand(90001)]],
            'owed_before' => $hasCash ? [] : array_combine($members, array_map(fn () => $rand(30000), $members)),
            'cash_before' => $hasCash ? $rand(90000) : '0.00',
            'keeper' => mt_rand(0, 2) === 0 ? null : $members[array_rand($members)],
            'strict' => mt_rand(0, 1) === 1,
        ];
        $r = Settlement::close($in);

        // Replaying the transfers brings every member to their final state.
        $flow = [];
        foreach ($r['transfers'] as $t) {
            expect(Settlement::cents($t['amount']))->toBeGreaterThan(0);
            $flow[$t['from']] = ($flow[$t['from']] ?? 0) - Settlement::cents($t['amount']);
            $flow[$t['to']] = ($flow[$t['to']] ?? 0) + Settlement::cents($t['amount']);
        }
        expect(array_sum($flow))->toBe(0);
        $sumEqual = 0;
        foreach ($r['members'] as $k => $m) {
            $sumEqual += Settlement::cents($m['equal']);
            $credit = Settlement::cents($m['credit']);
            $expected = Settlement::cents($m['repaid']) - max(0, -$credit) + ($r['keeper'] === $k ? Settlement::cents($r['cash_after']) - Settlement::cents($r['cash_before']) : 0);
            expect($flow[$k] ?? 0)->toBe($expected)
                ->and(Settlement::cents($m['owed_after']))->toBeGreaterThanOrEqual(0);
        }
        expect($sumEqual)->toBe(Settlement::cents($in['equal_lines'][0]['amount']))
            ->and(Settlement::cents($r['cash_after']) === 0 || Settlement::cents($r['deficit_after']) === 0)->toBeTrue();
        if ($in['strict']) {
            $over = max(0, -Settlement::cents($r['totals']['result']));
            expect(array_sum(array_map(fn ($m) => Settlement::cents($m['catch_up_next']), $r['members'])))->toBe($over);
        }
    }
});

it('the cash box is handed over by whoever kept it when the keeper changes', function () {
    // February balances exactly; the 400 of the cash box are still held by
    // Monsieur, who kept it at January's closing. Madame keeps it from now on.
    $r = couple(['paid' => ['m' => '2600.00', 'f' => '1600.00'], 'cash_before' => '400.00', 'previous_keeper' => 'm', 'keeper' => 'f']);

    expect($r['cash_after'])->toBe('400.00')
        ->and($r['transfers'])->toBe([['from' => 'm', 'to' => 'f', 'amount' => '400.00']]);

    // Same keeper as before: nothing moves.
    expect(couple(['paid' => ['m' => '2600.00', 'f' => '1600.00'], 'cash_before' => '400.00', 'keeper' => 'm'])['transfers'])->toBe([]);
});

it('an equal-parts line planned for one member is theirs alone', function () {
    // Allowance planned 150 for Madame and 100 for Monsieur: not 125 each.
    $r = Settlement::close([
        'members' => ['m', 'f'],
        'due' => ['m' => '3000.00', 'f' => '2000.00'],
        'paid' => ['m' => '2900.00', 'f' => '1850.00'],
        'equal_lines' => [
            ['key' => 'p:f', 'label' => 'Montant personnel', 'amount' => '150.00', 'member' => 'f'],
            ['key' => 'p:m', 'label' => 'Montant personnel', 'amount' => '100.00', 'member' => 'm'],
            ['key' => 'c', 'label' => 'Contributions', 'amount' => '0.01'],
        ],
    ]);

    expect(col($r, 'equal'))->toBe(['m' => '100.01', 'f' => '150.00'])
        ->and(col($r, 'position'))->toBe(['m' => '0.01', 'f' => '0.00'])
        ->and($r['totals']['equal'])->toBe('250.01');
    expect(fn () => Settlement::close(['members' => ['m'], 'equal_lines' => [['key' => 'x', 'label' => 'x', 'amount' => '1', 'member' => 'z']]]))
        ->toThrow(InvalidArgumentException::class);
});
