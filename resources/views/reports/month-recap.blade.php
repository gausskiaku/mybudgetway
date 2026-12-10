@php
    use App\Modules\Engine\Settlement;
    use App\Modules\Shared\Support\Format;
    use Carbon\CarbonImmutable;
    $cur = $r['currency'];
    $s = $r['statement'];
    $row = $r['row'];
    $neg = fn ($a) => str_starts_with((string) $a, '-') ? 'neg' : '';
    $num = fn ($a) => Format::number($a);
    $gap = fn ($actual, $planned) => \App\Modules\Engine\Support\M::str(\App\Modules\Engine\Support\M::of($actual, $cur)->minus(\App\Modules\Engine\Support\M::of($planned, $cur)));
    $monthName = Format::month(CarbonImmutable::parse($r['month'].'-01'));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('recap.pdf.title') }} · {{ $monthName }}</title>
    <style>
        @page { margin: 28px 32px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #111417; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        h2 { font-size: 12.5px; margin: 16px 0 5px; padding-bottom: 3px; border-bottom: 2px solid #39B982; }
        p { margin: 3px 0; }
        .muted { color: #56616A; }
        .small { font-size: 8.5px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 4px 6px; border-bottom: 1px solid #D9DFDC; vertical-align: top; }
        th { text-align: left; color: #56616A; font-weight: normal; }
        .num { text-align: right; white-space: nowrap; }
        .neg { color: #C3322A; }
        .total td { font-weight: bold; border-top: 2px solid #111417; border-bottom: 0; }
        .head td { border: 0; padding: 0; }
        .kpi { background: #F1F6F3; border-radius: 6px; padding: 8px 10px; }
        .kpi .label { color: #56616A; font-size: 8.5px; }
        .kpi .value { font-size: 14px; font-weight: bold; }
        .badge { color: #C3322A; }
        footer { position: fixed; bottom: -26px; left: 0; right: 0; font-size: 8px; color: #56616A; }
    </style>
</head>
<body>
    <footer>{{ brand_name() }} · {{ $r['workspace']->name }} · {{ $monthName }} · {{ __('recap.pdf.confidential') }}</footer>

    <table class="head"><tr>
        <td>
            <h1>{{ __('recap.pdf.title') }} · {{ $monthName }}</h1>
            <p class="muted">{{ $r['workspace']->name }} ·
                @if ($r['closed'] && $r['closed_at'])
                    {{ __('recap.pdf.closed', ['date' => Format::date($r['closed_at']->toImmutable()), 'name' => $r['closed_by'] ?? '—']) }}
                @else
                    <span class="badge">{{ __('recap.pdf.not_closed') }}</span>
                @endif
            </p>
        </td>
        <td class="num muted small">{{ __('recap.pdf.generated', ['date' => Format::date(now()->toImmutable())]) }}</td>
    </tr></table>

    {{-- Key figures --}}
    <table style="margin-top: 10px;"><tr class="head">
        <td style="width: 25%; padding-right: 6px;"><div class="kpi"><div class="label">{{ __('recap.mail.opening') }}</div><div class="value {{ $neg($s['opening']) }}">{{ Format::money($s['opening'], $cur) }}</div></div></td>
        <td style="width: 25%; padding-right: 6px;"><div class="kpi"><div class="label">{{ __('recap.mail.income') }}</div><div class="value">{{ Format::money($s['income'], $cur) }}</div></div></td>
        <td style="width: 25%; padding-right: 6px;"><div class="kpi"><div class="label">{{ __('recap.mail.expenses') }}</div><div class="value">{{ Format::money($s['expenses'], $cur) }}</div></div></td>
        <td style="width: 25%;"><div class="kpi"><div class="label">{{ __('recap.mail.closing') }}</div><div class="value {{ $neg($s['closing']) }}">{{ Format::money($s['closing'], $cur) }}</div></div></td>
    </tr></table>

    {{-- Plan against actual, for the month only (positive gap = better) --}}
    @php($pl = $r['plan'])
    @php($judge = fn ($g) => $g === null ? '' : (str_starts_with($g, '-') ? 'neg' : ''))
    <h2>{{ __('recap.pdf.statement') }}</h2>
    <table>
        <thead><tr><th>{{ __('recap.pdf.line') }}</th><th class="num">{{ __('recap.pdf.planned') }}</th><th class="num">{{ __('recap.pdf.actual') }}</th><th class="num">{{ __('recap.pdf.gap') }}</th></tr></thead>
        <tbody>
            @foreach ([['+', 'recap.mail.income', 'income'], ['−', 'recap.mail.expenses', 'expenses'], ['−', 'recap.mail.savings', 'savings'], ['±', 'recap.mail.other', 'other']] as [$sign, $label, $k])
                <tr><td>{{ $sign }} {{ __($label) }}</td><td class="num">{{ $num($pl[$k]['planned']) }}</td><td class="num">{{ $num($pl[$k]['actual']) }}</td>
                    <td class="num {{ $judge($pl[$k]['gap']) }}">{{ $pl[$k]['gap'] === null ? '' : Format::money($pl[$k]['gap'], $cur, signed: true) }}</td></tr>
            @endforeach
            <tr class="total"><td>= {{ __('recap.pdf.result') }}</td><td class="num">{{ $num($pl['result']['planned']) }}</td><td class="num {{ $neg($pl['result']['actual']) }}">{{ $num($pl['result']['actual']) }}</td>
                <td class="num">{{ Format::money($pl['result']['gap'], $cur, signed: true) }}</td></tr>
        </tbody>
    </table>
    @if (Settlement::cents($r['provisions']) !== 0 || Settlement::cents($r['provision_release']) !== 0 || Settlement::cents($r['reserve']) !== 0)
        <table style="margin-top: 6px;"><tbody>
            @if (Settlement::cents($r['provisions']) !== 0)<tr><td>{{ __('recap.pdf.provisions') }}</td><td class="num">{{ Format::money($r['provisions'], $cur) }}</td></tr>@endif
            @if (Settlement::cents($r['provision_release']) !== 0)<tr><td>{{ __('recap.pdf.provision_release') }}</td><td class="num">{{ Format::money($r['provision_release'], $cur) }}</td></tr>@endif
            <tr><td><strong>{{ __('recap.pdf.reserve') }}</strong></td><td class="num"><strong>{{ Format::money($r['reserve'], $cur) }}</strong></td></tr>
        </tbody></table>
    @endif
    <p class="muted small">{{ __('recap.pdf.gap_hint') }} {{ __('recap.pdf.other_hint') }}</p>

    @if ($s['other_parts'] !== [])
        <p style="margin-top: 6px;"><strong>{{ __('recap.pdf.other_parts') }}</strong></p>
        <table>
            <tbody>
                @foreach ($s['other_parts'] as $k => $a)
                    <tr><td>{{ __('recap.pdf.parts.'.$k) }}</td><td class="num">{{ Format::money($a, $cur, signed: true) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>{{ __('recap.pdf.opening_closing') }}</h2>
    <table>
        <tbody>
            <tr><td>{{ __('recap.mail.opening') }}</td><td class="num {{ $neg($s['opening']) }}">{{ Format::money($s['opening'], $cur) }}</td></tr>
            <tr><td>{{ __('recap.pdf.month_change') }}</td><td class="num {{ $neg($s['result']) }}">{{ Format::money($s['result'], $cur, signed: true) }}</td></tr>
            <tr class="total"><td>{{ __('recap.mail.closing') }}</td><td class="num {{ $neg($s['closing']) }}">{{ Format::money($s['closing'], $cur) }}</td></tr>
        </tbody>
    </table>
    <p class="muted small">{{ $r['reconciliation']
        ? __('recap.pdf.reconciled', ['date' => Format::date($r['reconciliation']['on']), 'month' => Format::month(CarbonImmutable::parse($r['reconciliation']['month'].'-01')), 'difference' => Format::money($r['reconciliation']['difference'], $cur, signed: true)])
        : __('recap.pdf.not_reconciled') }}</p>
    <p>{{ $r['savings_rate']['actual'] !== null
        ? __('recap.pdf.savings_rate', ['actual' => Format::percent($r['savings_rate']['actual']), 'planned' => $r['savings_rate']['planned'] !== null ? Format::percent($r['savings_rate']['planned']) : '—'])
        : __('recap.pdf.savings_rate_none') }} <span class="muted">{{ __('recap.pdf.savings_rate_note') }}</span></p>

    {{-- Spending by category --}}
    <h2>{{ __('recap.pdf.categories') }}</h2>
    @if ($r['categories']->isEmpty())
        <p class="muted">{{ __('recap.pdf.no_categories') }}</p>
    @else
        <table>
            <thead><tr><th>{{ __('recap.pdf.category') }}</th><th class="num">{{ __('recap.pdf.planned') }}</th><th class="num">{{ __('recap.pdf.actual') }}</th><th class="num">{{ __('recap.pdf.remaining') }}</th><th class="num">{{ __('recap.pdf.used') }}</th><th>{{ __('recap.pdf.status') }}</th></tr></thead>
            <tbody>
                @foreach ($r['categories'] as $c)
                    <tr>
                        <td>{{ $c->label }}</td>
                        <td class="num">{{ $num($c->planned) }}</td>
                        <td class="num">{{ $num($c->actual) }}</td>
                        <td class="num {{ $neg($c->remaining) }}">{{ $num($c->remaining) }}</td>
                        <td class="num">{{ $c->usedPct !== null ? Format::percent($c->usedPct) : '—' }}</td>
                        <td class="{{ in_array($c->status, ['exceeded', 'unplanned'], true) ? 'neg' : '' }}">{{ __('finance.status.'.$c->status) }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td>{{ __('planning.total') }}</td><td class="num">{{ $num($row->plannedExpenses) }}</td><td class="num">{{ $num($row->actualExpenses) }}</td><td class="num {{ $neg($gap($row->plannedExpenses, $row->actualExpenses)) }}">{{ $num($gap($row->plannedExpenses, $row->actualExpenses)) }}</td><td></td><td></td></tr>
            </tbody>
        </table>
    @endif

    {{-- Previous month --}}
    @if ($r['previous'])
        @php($pm = $r['previous'])
        <h2>{{ __('recap.pdf.previous', ['month' => Format::month(CarbonImmutable::parse($pm['month'].'-01'))]) }}</h2>
        <table>
            <thead><tr><th>{{ __('recap.pdf.line') }}</th><th class="num">{{ Format::month(CarbonImmutable::parse($pm['month'].'-01'), true) }}</th><th class="num">{{ Format::month(CarbonImmutable::parse($r['month'].'-01'), true) }}</th><th class="num">{{ __('recap.pdf.change') }}</th></tr></thead>
            <tbody>
                @foreach ([['recap.mail.income', 'income', $row->actualIncome], ['recap.mail.expenses', 'expenses', $row->actualExpenses], ['recap.mail.savings', 'savings', $row->actualSavings], ['recap.pdf.result', 'result', $row->actualResult], ['recap.mail.closing', 'closing', $row->actualClosing]] as [$label, $key, $now])
                    <tr><td>{{ __($label) }}</td><td class="num {{ $neg($pm[$key]) }}">{{ $num($pm[$key]) }}</td><td class="num {{ $neg($now) }}">{{ $num($now) }}</td><td class="num">{{ Format::money($gap($now, $pm[$key]), $cur, signed: true) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- By member --}}
    @if (count($r['members']) > 1)
        <h2>{{ __('recap.pdf.members') }}</h2>
        <table>
            <thead><tr><th>{{ __('recap.pdf.member') }}</th><th class="num">{{ __('finance.actual_income') }}</th><th class="num">{{ __('finance.actual_expenses') }}</th></tr></thead>
            <tbody>
                @foreach ($r['members'] as $m)
                    <tr><td>{{ $m['member'] }}</td><td class="num">{{ $num($m['income']) }}</td><td class="num">{{ $num($m['expenses']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Household settlement --}}
    @if ($r['settlement'])
        <h2>{{ __('recap.pdf.settlement') }}</h2>
        @foreach ($r['settlement']['lines'] as $line)<p>{{ $line }}</p>@endforeach
        @if ($r['settlement']['has_transfers'])
            <p class="muted">{{ $r['settlement']['settled'] ? __('recap.pdf.settled') : __('recap.pdf.not_settled') }}</p>
        @endif
    @endif

    {{-- Debts --}}
    @if ($r['debts'])
        @php($dt = $r['debts']['totals'])
        <h2>{{ __('recap.pdf.debts', ['date' => Format::date($r['as_of'])]) }}</h2>
        <p>{{ __('recap.pdf.i_owe') }}{{ __('recap.pdf.colon') }} <strong>{{ Format::money($dt['i_owe'], $cur) }}</strong> · {{ __('recap.pdf.owed_to_me') }}{{ __('recap.pdf.colon') }} <strong>{{ Format::money($dt['owed_to_me'], $cur) }}</strong></p>
        <table>
            <thead><tr><th>{{ __('recap.pdf.who') }}</th><th>{{ __('recap.pdf.direction') }}</th><th class="num">{{ __('recap.pdf.remaining') }}</th><th>{{ __('recap.pdf.due') }}</th></tr></thead>
            <tbody>
                @foreach ($r['debts']['open'] as $d)
                    <tr><td>{{ $d['name'] }}</td><td>{{ $d['i_owe'] ? __('recap.pdf.i_owe') : __('recap.pdf.owed_to_me') }}</td><td class="num">{{ $num($d['remaining']) }}</td>
                        <td class="{{ $d['overdue'] ? 'neg' : '' }}">{{ $d['due'] ? Format::date($d['due']) : '—' }}{{ $d['overdue'] ? ' · '.__('recap.pdf.overdue') : '' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Net worth --}}
    @if ($r['net_worth'])
        @php($nw = $r['net_worth'])
        <h2>{{ __('recap.pdf.net_worth') }}</h2>
        <table>
            <thead><tr><th>{{ __('recap.pdf.line') }}</th>@if ($nw['before'])<th class="num">{{ Format::month(CarbonImmutable::parse($r['month'].'-01')->subMonth(), true) }}</th>@endif<th class="num">{{ Format::month(CarbonImmutable::parse($r['month'].'-01'), true) }}</th>@if ($nw['before'])<th class="num">{{ __('recap.pdf.change') }}</th>@endif</tr></thead>
            <tbody>
                @foreach (['assets', 'liabilities', 'net'] as $k)
                    <tr class="{{ $k === 'net' ? 'total' : '' }}"><td>{{ __('recap.pdf.'.$k) }}</td>
                        @if ($nw['before'])<td class="num">{{ $num($nw['before'][$k]) }}</td>@endif
                        <td class="num {{ $neg($nw['now'][$k]) }}">{{ $num($nw['now'][$k]) }}</td>
                        @if ($nw['before'])<td class="num">{{ Format::money($gap($nw['now'][$k], $nw['before'][$k]), $cur, signed: true) }}</td>@endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($r['net_worth'] && $r['net_worth']['last_value'])
        <p class="muted small">{{ __('recap.pdf.last_value', ['month' => Format::month(CarbonImmutable::parse($r['net_worth']['last_value'].'-01'))]) }}</p>
    @endif

    {{-- Goals --}}
    @if ($r['goals'] !== [] || $r['emergency'])
        <h2>{{ __('recap.pdf.goals', ['date' => Format::date($r['as_of'])]) }}</h2>
        @if ($r['emergency'])
            <p>{{ $r['emergency']['months'] !== null
                ? __('recap.pdf.emergency', ['date' => Format::date($r['as_of']), 'months' => $r['emergency']['months'], 'target' => $r['emergency']['target_months']])
                : __('recap.pdf.emergency_none', ['date' => Format::date($r['as_of']), 'saved' => Format::money($r['emergency']['saved'], $cur)]) }}</p>
        @endif
        @if ($r['goals'] !== [])
            <table>
                <thead><tr><th>{{ __('recap.pdf.goal') }}</th><th class="num">{{ __('recap.pdf.saved') }}</th><th class="num">{{ __('recap.pdf.target') }}</th><th class="num">%</th></tr></thead>
                <tbody>
                    @foreach ($r['goals'] as $g)
                        <tr><td>{{ $g['name'] }}{{ $g['reached'] ? ' · '.__('recap.pdf.reached') : '' }}</td><td class="num">{{ $num($g['saved']) }}</td><td class="num">{{ $g['no_target'] ? '—' : $num($g['target']) }}</td><td class="num">{{ $g['no_target'] ? '—' : Format::percent($g['progress']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    <p class="muted small" style="margin-top: 14px;">{{ __('recap.pdf.amounts_in', ['currency' => $cur]) }}</p>
</body>
</html>
