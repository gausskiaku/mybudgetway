<?php

use App\Modules\Engine\FinancialEngine;
use App\Modules\Engine\Input\EngineInput;
use App\Modules\Engine\Input\ExpenseLine;
use App\Modules\Engine\Input\IncomeLine;
use App\Modules\Engine\Input\MonthInput;
use App\Modules\Engine\Input\SavingsLine;
use App\Modules\Engine\Result\EngineResult;

/**
 * Builds a month where income is planned AND received in full and
 * expenses are planned AND spent in full (plan = reality).
 */
function realisedMonth(string $income, string $expenses, string $category = 'general'): MonthInput
{
    return new MonthInput(
        incomeLines: [new IncomeLine('salary', $income, IncomeLine::RECEIVED, $income)],
        expenseLines: [$category => new ExpenseLine($category, $expenses, $expenses, ucfirst($category))],
    );
}

function plannedMonth(string $income, array $expenses = [], array $savings = [], string $adjust = '0', bool $closed = false, string $incomeStatus = IncomeLine::EXPECTED, string $actualIncome = '0', string $otherIncome = '0'): MonthInput
{
    $lines = [];
    foreach ($expenses as $key => [$planned, $actual]) {
        $lines[$key] = new ExpenseLine($key, $planned, $actual, ucfirst($key));
    }
    $sav = [];
    foreach ($savings as $key => [$planned, $actual]) {
        $sav[$key] = new SavingsLine($key, $planned, $actual, ucfirst($key));
    }

    return new MonthInput(
        incomeLines: $income === '0' ? [] : [new IncomeLine('salary', $income, $incomeStatus, $actualIncome)],
        expenseLines: $lines,
        savingsLines: $sav,
        otherIncome: $otherIncome,
        adjustments: $adjust,
        closed: $closed,
    );
}

function runEngine(array $months, string $start, string $end, string $current, string $opening = '0', ?string $today = null, int $warn = 80, int $exceed = 100): EngineResult
{
    return (new FinancialEngine)->run(new EngineInput('CAD', $opening, $start, $end, $current, $months, $warn, $exceed, $today));
}

function engineInput(array $months, string $start, string $end, string $current, string $opening = '0', ?string $today = null): EngineInput
{
    return new EngineInput('CAD', $opening, $start, $end, $current, $months, 80, 100, $today);
}
