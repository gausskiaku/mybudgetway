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
- `DEBT` debts between people (signed, in all three chains): +borrowed / −lent on the loan date (unless the debt existed before), −repaid / +received for each repayment. Never income, spending or savings.
- `DUE` what is still owed on my debts due this month (an overdue one in the current month): projection only. Money owed to me is not counted in advance (prudence). For a debt with planned repayments, `DUE` is the occurrences not confirmed yet up to the end of the current month (the due date is then not counted).
- `PDEBT` debt flows of the plan: `DEBT` with the confirmed scheduled repayments replaced by the schedule itself (every occurrence: "100 a month to Mum"), so a planned repayment lowers the planned balance and "left to assign" every month, and confirming it is never counted twice. Occurrences still to come are amortized from the remaining principal (interest per period = annual rate ÷ periods per year, half up); the schedule stops when the debt is repaid. Interest paid is kept on each repayment and never lowers the principal.
- Net worth (`Engine\NetWorth`): assets valued by hand (last value carried forward) − principal still owed on my debts, month by month. Household split (`Engine\Split`): equal, typed percentages (total 100), income, fixed contributions; cents half up, the last member takes the rest so the shares add up exactly.
- `PROV` planned provisions for yearly bills, `REL` the reserve released to pay a bill (see below).

## Chains

```
Planned    PC_m = PC_{m-1} + PI_m − PE_m − PS_m − PROV_m + REL_m + ADJ_m + PDEBT_m    PC_{start−1} = opening balance
Actual     AC_m = AC_{m-1} + AI_m − AE_m − AS_m + ADJ_m + DEBT_m             AC_{start−1} = opening balance
Projected  FC_m = AC_m                                          past months, or current month closed
           FC_cur = AC_{cur−1} + (AI + still expected) − Σc max(PE_c, AE_c) − max(PS, AS) − PROV + REL + ADJ + DEBT + DUE
           FC_m = FC_{m-1} + PI_m − PE_m − PS_m − PROV_m + REL_m + ADJ_m + DEBT_m + DUE_m  future months
```

## Provisions for yearly bills (one model)

A yearly bill is a main category with a **yearly amount** `A` and a **due month** `D` (1–12)
— "Annual bills" in Planning, a yearly line of the catalogue, "+ Add an annual bill", or a
recurring item "Every year" with "Spread with a monthly provision". Its 12-month cycle ends
with the due month and repeats every year. Provisioning starts in the month the bill is set up
(`provision_from`), never retroactively. `Provisions::schedule()` computes, month by month:

```
n_m      = months from m to the next due month, inclusive (minimum 1)
PROV_m   = max(0, A − R_start) ÷ n_m, rounded half-up to the cent      (planned set-aside)
R_end    = R_start + PROV_m                                             (planned reserve, carried forward)
in D:    REL = min(R_end, planned spending of the category in D)        (the bill is paid from the reserve)
         R_start of the next month = R_end − REL                        (an unused part stays for the next cycle)
```

- Example: 1 200 due in October, starting in April → 7 months: 171.43 × 6 then 171.42 (the
  last share absorbs the rounding); in October the 1 200 bill is offset by the 1 200 released,
  so the planned balance does not drop at once. Starting in August → 400 a month; from
  November the next cycle is 100 a month.
- `PROV` lowers **Left to assign** (`PI − PE − PS − PROV + REL`) and the planned and projected
  balances every month; `REL` gives it back in the due month.
- The actual chain is real money and has no provisions. **Planned reserve** = `R_end` of the
  month; **actual reserve** = planned reserve − (actual spending on the category in the cycle −
  `REL`), i.e. what was set aside minus what was really paid. Both are shown, labelled.
- In the variance breakdown the provisions are their own part, `Σ(PROV − REL)` up to the month
  (money set aside is not spent, so it shows as "ahead of plan"); the parts still add up exactly.
- A yearly amount without a due month is only an indication (it is planned month by month).
- Warning on the dashboard within 60 days of the bill when the plan must catch up (a share above
  `A ÷ 12`) or the actual reserve is behind the planned one.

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
savings differences, provisions for yearly bills, adjustments (always 0, present in both chains). A `check` field is always
`0.00` — tested.

## Goals

`remaining = target − saved`, `months needed = ceil(remaining / monthly)`, estimated month,
`required monthly = remaining / months left` (rounded up). A goal always has a positive target:
a target of 0 is shown as "no target yet" (0 %, never reached, no estimate). Contributions lower the available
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
