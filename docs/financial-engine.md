# Financial engine

`App\Modules\Engine` is the only place where money figures are computed. It is pure PHP
(no Eloquent, no HTTP, no facades — enforced by an architecture test). The dashboard, planning
views, reports, exports and what-if scenarios all call it; none computes money on its own.

```
database ──(grouped SQL)──> Insights\Services\LedgerReader ──> EngineInput
EngineInput ──> FinancialEngine::run() ──> EngineResult (one MonthResult per month)
```

## Money

- Stored as `DECIMAL(15,2)`; handled as `Brick\Money\Money` with a fixed 2-decimal context.
- No float ever touches an amount. Inputs with more than two decimals throw instead of rounding.
- Laravel's `->sum()` converts decimals to float, so the code uses `Shared\Support\Dec::sum()`
  (MySQL's exact decimal string).
- The only rounding is half-up to the cent when a percentage change creates fractions
  (what-if), and "required monthly saving" which rounds **up** so the goal is met.
- User input accepts `1 234,56`, `1234.56` and sums like `12+8+30` (exact decimal parsing).

## Timeline

One continuous monthly timeline from the workspace start month; no yearly reset. A year is a
12-month slice. Months without data still produce a row (zeros, balance carried forward).

## Monthly totals (month m)

- `PI, PE, PS` planned income, expenses, savings allocations (plan entries).
- `AI` actual income (received; linked receipts + unplanned income), `AE` actual expenses
  (subcategories roll up to their main category), `AS` goal contributions − withdrawals
  (the "already saved" initial amount is excluded).
- `ADJ` balance adjustments (in all three chains).

## Chains

```
Planned    PC_m = PC_{m-1} + PI_m − PE_m − PS_m + ADJ_m          PC_{start−1} = opening balance
Actual     AC_m = AC_{m-1} + AI_m − AE_m − AS_m + ADJ_m          AC_{start−1} = opening balance
Projected  FC_m = AC_m                                          past months, or current month closed
           FC_cur = AC_{cur−1} + (AI + still expected) − Σc max(PE_c, AE_c) − max(PS, AS) + ADJ
           FC_m = FC_{m-1} + PI_m − PE_m − PS_m + ADJ_m        future months
```

"Still expected" = planned income lines not marked received (and not cancelled). Spending above
plan counts in full; spending below plan assumes the rest will still be spent — until the month
is closed.

## Category status (alerts)

Exact comparison `actual × 100 ≥ planned × threshold`: **Normal** below 80 %, **Warning** from 80 %
to below 100 %, **Exceeded** at 100 % and above, **Unplanned** when the plan is 0 and money was
spent. Thresholds per workspace, overridable per category. Yearly status uses year-to-date totals.
Every status is shown with a word, never only a colour.

## Variance (planned vs actual)

`VarianceBreakdown` splits `AC − PC` into: income received below/above plan, income delayed
(expected date passed, nothing received), over/under-spending per category (largest first),
savings differences, adjustments (always 0, present in both chains). A `check` field is always
`0.00` — tested.

## Goals

`remaining = target − saved`, `months needed = ceil(remaining / monthly)`, estimated month,
`required monthly = remaining / months left` (rounded up). Contributions lower the available
balance but are reported as savings, never spending.

## Warnings (dashboard, shown once)

Planned spending + savings above planned income; projected balance negative at month end;
first month the projection turns negative within 12 months; spending above available money;
actual vs planned gap above 500 and 10 %.

## What-if

A scenario is a list of changes (target, mode set/add/percent, amount, start, optional end or
one-time). `ScenarioService` layers them over the real plan for the horizon (3/6/12/24 months),
starting from the projected balance at the end of the previous month, and runs the **same**
engine. An empty scenario gives exactly the engine's projection (tested). Applying shows the exact
plan entries that change, then writes them through `PlanningService` (revisions tagged with the
scenario). Transactions are never touched (tested).

## Tests

`tests/Unit/Engine` covers spec test cases 1–14 and 18 plus Scenarios E, F and G as fixtures;
`tests/Feature/Finance`, `Planning`, `Ledger`, `Goals`, `Insights`, `Scenarios` and `Acceptance`
cover cases 15–17, 19, 20 and Scenario D against MySQL.
