@php use App\Modules\Shared\Support\Format; $cur = $report['currency']; $t = $report['totals']; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('reports.title') }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #111417; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 18px 0 6px; }
        .muted { color: #56616A; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 4px 6px; border-bottom: 1px solid #D9DFDC; }
        th { text-align: left; color: #56616A; font-weight: normal; }
        .num { text-align: right; white-space: nowrap; }
        .neg { color: #C3322A; }
        tfoot td { font-weight: bold; border-top: 2px solid #111417; }
    </style>
</head>
<body>
    <h1>{{ __('reports.title') }} · {{ $workspace->name }}</h1>
    <p class="muted">{{ Format::month($report['from'].'-01') }} – {{ Format::month($report['to'].'-01') }} · {{ __('reports.generated', ['date' => Format::date(now()->toImmutable())]) }}</p>

    <h2>{{ __('reports.monthly') }}</h2>
    <table>
        <thead><tr>
            <th>{{ __('reports.columns.month') }}</th>
            <th class="num">{{ __('finance.planned_income') }}</th><th class="num">{{ __('finance.actual_income') }}</th>
            <th class="num">{{ __('finance.planned_expenses') }}</th><th class="num">{{ __('finance.actual_expenses') }}</th>
            <th class="num">{{ __('planning.savings') }}</th><th class="num">{{ __('reports.actual_result') }}</th>
            <th class="num">{{ __('finance.planned_balance') }}</th><th class="num">{{ __('finance.actual_balance') }}</th>
        </tr></thead>
        <tbody>
            @foreach ($report['rows'] as $r)
                <tr>
                    <td>{{ Format::month($r->month.'-01') }}</td>
                    <td class="num">{{ Format::number($r->plannedIncome) }}</td><td class="num">{{ Format::number($r->actualIncome) }}</td>
                    <td class="num">{{ Format::number($r->plannedExpenses) }}</td><td class="num">{{ Format::number($r->actualExpenses) }}</td>
                    <td class="num">{{ Format::number($r->actualSavings) }}</td>
                    <td class="num {{ str_starts_with($r->actualResult, '-') ? 'neg' : '' }}">{{ Format::number($r->actualResult) }}</td>
                    <td class="num">{{ Format::number($r->plannedClosing) }}</td>
                    <td class="num {{ str_starts_with($r->actualClosing, '-') ? 'neg' : '' }}">{{ $r->isFuture() ? '—' : Format::number($r->actualClosing) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot><tr>
            <td>{{ __('planning.total') }}</td>
            <td class="num">{{ Format::number($t['plannedIncome']) }}</td><td class="num">{{ Format::number($t['actualIncome']) }}</td>
            <td class="num">{{ Format::number($t['plannedExpenses']) }}</td><td class="num">{{ Format::number($t['actualExpenses']) }}</td>
            <td class="num">{{ Format::number($t['actualSavings']) }}</td><td class="num">{{ Format::number($t['actualResult']) }}</td>
            <td class="num">{{ Format::number($t['plannedClosing']) }}</td><td class="num">{{ Format::number($t['actualClosing']) }}</td>
        </tr></tfoot>
    </table>

    <h2>{{ __('reports.by_category') }}</h2>
    <table>
        <thead><tr><th>{{ __('reports.columns.category') }}</th><th class="num">{{ __('finance.planned') }}</th><th class="num">{{ __('finance.actual') }}</th><th class="num">{{ __('finance.remaining') }}</th><th>{{ __('reports.columns.status') }}</th></tr></thead>
        <tbody>
            @foreach ($report['categories'] as $c)
                <tr><td>{{ $c->label }}</td><td class="num">{{ Format::number($c->planned) }}</td><td class="num">{{ Format::number($c->actual) }}</td>
                    <td class="num {{ str_starts_with($c->remaining, '-') ? 'neg' : '' }}">{{ Format::number($c->remaining) }}</td><td>{{ __('finance.status.'.($report['monthlyStatus'][$c->key]['status'] ?? $c->status)) }}</td></tr>
            @endforeach
        </tbody>
    </table>

    <h2>{{ __('reports.by_member') }}</h2>
    <table>
        <thead><tr><th>{{ __('reports.columns.member') }}</th><th class="num">{{ __('finance.actual_expenses') }}</th><th class="num">{{ __('finance.actual_income') }}</th></tr></thead>
        <tbody>
            @foreach ($report['members'] as $m)
                <tr><td>{{ $m['member'] }}</td><td class="num">{{ Format::number($m['expenses']) }}</td><td class="num">{{ Format::number($m['income']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <p class="muted">{{ __('reports.amounts_in', ['currency' => $cur]) }}</p>
</body>
</html>
