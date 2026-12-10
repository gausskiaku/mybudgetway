@php
    use App\Modules\Engine\Settlement;
    use App\Modules\Engine\Support\M;
    use App\Modules\Shared\Support\Format;
    use Carbon\CarbonImmutable;
    use Illuminate\Support\HtmlString;

    $cur = $r['currency'];
    $s = $r['statement'];
    $row = $r['row'];
    $neg = fn ($a) => str_starts_with((string) $a, '-') ? 'neg' : '';
    $num = fn ($a) => Format::number($a);
    $gap = fn ($actual, $planned) => M::str(M::of($actual, $cur)->minus(M::of($planned, $cur)));
    $start = CarbonImmutable::parse($r['month'].'-01');
    $monthName = Format::month($start);
    $accent = (string) (settings('brand.accent') ?: '#39B982');
    // Text typed by people (categories, names) may hold letters the bundled
    // Inter subset lacks: those lines fall back to DejaVu, which has them.
    $u = fn ($text) => preg_match('/[^\x{0000}-\x{00FF}\x{0131}\x{0152}\x{0153}\x{02BB}\x{02BC}\x{02C6}\x{02DA}\x{02DC}\x{2000}-\x{206F}\x{20AC}\x{2122}\x{2212}]/u', (string) $text)
        ? new HtmlString('<span class="alt">'.e($text).'</span>')
        : $text;
    $fontsDir = $fonts ?? null;
    $d = ($d ?? null) ?: ["summary" => [], "gauges" => [], "top" => [], "alerts" => []];
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('recap.pdf.title') }} · {{ $monthName }}</title>
    <style>
        @if ($fontsDir)
        @font-face { font-family: 'Inter'; font-weight: 400; src: url('{{ $fontsDir }}/Inter-400.ttf') format('truetype'); }
        @font-face { font-family: 'Inter'; font-weight: 600; src: url('{{ $fontsDir }}/Inter-600.ttf') format('truetype'); }
        @font-face { font-family: 'Inter'; font-weight: 700; src: url('{{ $fontsDir }}/Inter-700.ttf') format('truetype'); }
        @endif
        @page { margin: 34px 40px 58px; }
        body { font-family: 'Inter', 'DejaVu Sans', sans-serif; font-size: 9.5px; line-height: 1.45; color: #1D2327; }
        .alt { font-family: 'DejaVu Sans', sans-serif; }
        p { margin: 3px 0; }
        strong, b { font-weight: 600; }
        .muted { color: #6B7680; }
        .small { font-size: 8px; }
        table { width: 100%; border-collapse: collapse; }
        .num { text-align: right; white-space: nowrap; }
        .neg { color: #B4322B; }

        /* Letterhead */
        .letterhead td { vertical-align: middle; padding: 0; }
        .brand { font-size: 13px; font-weight: 700; color: #0F1315; }
        .brand img { width: 26px; height: 26px; vertical-align: middle; margin-right: 7px; border-radius: 6px; }
        .doc-kind { font-size: 8px; font-weight: 600; letter-spacing: 1.4px; text-transform: uppercase; color: {{ $accent }}; }
        .doc-month { font-size: 19px; font-weight: 700; color: #0F1315; line-height: 1.15; }
        .rule { height: 3px; background: {{ $accent }}; margin: 12px 0 14px; }

        /* Who and when */
        .meta td { vertical-align: top; padding: 0; }
        .meta .label { font-size: 7.5px; font-weight: 600; letter-spacing: 0.9px; text-transform: uppercase; color: #6B7680; }
        .meta .who { font-size: 12px; font-weight: 700; color: #0F1315; margin-top: 2px; }
        .facts td { padding: 1.5px 0; font-size: 9px; }
        .facts td.k { color: #6B7680; width: 70px; }

        /* Summary band: opening + in − out = closing */
        .band { margin: 16px 0 6px; }
        .band td { width: 25%; padding: 10px 12px; background: #F4F7F5; border-right: 2px solid #FFFFFF; vertical-align: top; }
        .band td.closing { background: #0F1315; color: #FFFFFF; border-right: 0; }
        .band .k { font-size: 7.5px; font-weight: 600; letter-spacing: 0.7px; text-transform: uppercase; color: #6B7680; }
        .band td.closing .k { color: #A9B4BB; }
        .band .v { font-size: 14px; font-weight: 700; margin-top: 3px; white-space: nowrap; }
        .band .op { color: #8C969E; font-weight: 400; }

        /* Sections and tables */
        h2 { font-size: 8px; font-weight: 700; letter-spacing: 1.1px; text-transform: uppercase; color: #0F1315; margin: 20px 0 6px; padding-bottom: 5px; border-bottom: 1px solid #0F1315; }
        h2 .n { color: {{ $accent }}; margin-right: 6px; }
        .grid th { font-size: 7.5px; font-weight: 600; letter-spacing: 0.5px; text-transform: uppercase; color: #6B7680; text-align: left; padding: 0 6px 5px; border-bottom: 1px solid #D5DCD8; }
        .grid th.num { text-align: right; }
        .grid td { padding: 5px 6px; border-bottom: 1px solid #ECF0EE; vertical-align: top; }
        .grid tr.total td { font-weight: 700; border-top: 1px solid #0F1315; border-bottom: 0; padding-top: 6px; }
        .grid tr.sub td { color: #4A545B; }
        .note { margin-top: 5px; font-size: 8px; color: #6B7680; }
        .pill { font-size: 7.5px; font-weight: 600; padding: 1px 5px; border-radius: 6px; }
        .pill.bad { color: #B4322B; background: #FCEBEA; }
        .pill.warn { color: #8A5A00; background: #FFF3DA; }
        .pill.ok { color: #1C7A50; background: #E8F5EE; }
        .keep { page-break-inside: avoid; }

        /* First page: summary and dashboard */
        .glance { margin-top: 18px; padding: 12px 16px; background: #F4F7F5; border-left: 3px solid {{ $accent }}; }
        .glance .k { font-size: 7.5px; font-weight: 600; letter-spacing: 1.1px; text-transform: uppercase; color: #6B7680; margin-bottom: 4px; }
        .glance p { font-size: 10px; margin: 3px 0; color: #1D2327; }
        .panel-title { font-size: 7.5px; font-weight: 700; letter-spacing: 1.1px; text-transform: uppercase; color: #0F1315; margin: 22px 0 10px; }
        .gauges td { width: 33%; text-align: center; vertical-align: top; padding: 0 6px; }
        .gauges img { width: 92px; height: 92px; }
        .gauges .gl { font-size: 10px; font-weight: 700; margin-top: 4px; color: #0F1315; }
        .gauges .gt { font-size: 8px; color: #6B7680; }
        .cols > tbody > tr > td { vertical-align: top; padding: 0; }
        .bars td { padding: 3px 0; vertical-align: middle; font-size: 9px; }
        .bars .bl { width: 34%; padding-right: 8px; }
        .bars .ba { width: 22%; text-align: right; white-space: nowrap; padding-left: 8px; }
        .track { width: 100%; background: #EEF2F0; height: 8px; border-radius: 4px; }
        .fill { height: 8px; border-radius: 4px; }
        .alerts td { padding: 4px 0; font-size: 9px; vertical-align: top; border-bottom: 1px solid #ECF0EE; }
        .alerts .dot { width: 12px; color: #E5534B; font-weight: 700; }
        .alerts .ok { color: #1C7A50; }
        .newpage { page-break-before: always; }
        .glance { margin-top: 0; }
        .bars .bl { width: 30%; }
        td.side { width: 37%; background: #F4F7F5; padding: 12px 14px 14px; border-radius: 8px; }
        .side-title { font-size: 7.5px; font-weight: 700; letter-spacing: 1.1px; text-transform: uppercase; color: #0F1315; margin-bottom: 6px; }
        .sgauges td { vertical-align: middle; padding: 3px 0; }
        .sgauges td.ring { width: 54px; }
        .sgauges img { width: 46px; height: 46px; }
        .sgauges .gl { font-size: 9.5px; font-weight: 700; color: #0F1315; }
        .sgauges .gt { font-size: 7.5px; color: #6B7680; }
        .facts-side td { padding: 5px 0; border-bottom: 1px solid #E1E7E4; }
        .fk { font-size: 7.5px; color: #6B7680; }
        .fv { font-size: 12px; font-weight: 700; color: #0F1315; }
        .fv.neg { color: #B4322B; }
        .fs { font-size: 7.5px; color: #6B7680; }
        .goal { margin-bottom: 7px; }
        .goal td { padding: 0 0 2px; font-size: 9px; }
        .goal .gp { font-weight: 700; }
        .goal .track { height: 6px; }
        .goal .fill { height: 6px; }
        .legend { float: right; font-weight: 400; letter-spacing: 0; text-transform: none; color: #6B7680; font-size: 8px; }
        .sw { display: inline-block; width: 8px; height: 8px; border-radius: 2px; }
        .trend td { vertical-align: bottom; text-align: center; padding: 0 4px; }
        .trend > tbody > tr > td { border-bottom: 1px solid #D5DCD8; }
        .trend td.cur .m { font-weight: 700; color: #0F1315; }
        .pair { width: 64px; margin: 0 auto; }
        .pair td.slot { width: 30px; padding: 0 2px; vertical-align: bottom; height: 110px; }
        .bar { width: 100%; border-radius: 3px 3px 0 0; }
        .val { font-size: 6.5px; color: #6B7680; white-space: nowrap; margin-bottom: 2px; }
        .m { font-size: 8px; color: #6B7680; padding-top: 4px; }
        .detail-title { font-size: 13px; font-weight: 700; color: #0F1315; margin: 0 0 2px; }

        /* Running footer with page numbers */
        footer { position: fixed; bottom: -40px; left: 0; right: 0; font-size: 7.5px; color: #6B7680; border-top: 1px solid #D5DCD8; padding-top: 6px; }
        footer td { padding: 0 80px 0 0; }
    </style>
</head>
<body>
    <footer>
        <table><tr>
            <td>{{ brand_name() }} · {{ $u($r['workspace']->name) }} · {{ __('recap.pdf.title') }}, {{ $monthName }} · {{ __('recap.pdf.confidential') }}</td>
        </tr></table>
    </footer>

    {{-- Letterhead --}}
    <table class="letterhead"><tr>
        <td><span class="brand">@if ($logo ?? null)<img src="{{ $logo }}" alt="">@endif{{ brand_name() }}</span></td>
        <td class="num">
            <div class="doc-kind">{{ __('recap.pdf.title') }}</div>
            <div class="doc-month">{{ mb_strtoupper(mb_substr($monthName, 0, 1)).mb_substr($monthName, 1) }}</div>
        </td>
    </tr></table>
    <div class="rule"></div>

    {{-- Who it is for, and when --}}
    <table class="meta"><tr>
        <td style="width: 52%;">
            <div class="label">{{ __('recap.pdf.prepared_for') }}</div>
            <div class="who">{{ $u($r['workspace']->name) }}</div>
            @if (count($r['people'] ?? []) > 0)
                <div class="muted">{{ $u(implode(', ', $r['people'])) }}</div>
            @endif
        </td>
        <td>
            <table class="facts">
                <tr><td class="k">{{ __('recap.pdf.period') }}</td><td>{{ __('recap.pdf.period_value', ['from' => Format::date($start), 'to' => Format::date($start->endOfMonth())]) }}</td></tr>
                <tr><td class="k">{{ __('recap.pdf.closed_label') }}</td><td>
                    @if ($r['closed'] && $r['closed_at'])
                        {{ __('recap.pdf.closed_value', ['date' => Format::date($r['closed_at']->toImmutable()), 'name' => $r['closed_by'] ?? '—']) }}
                    @else
                        <span class="neg">{{ __('recap.pdf.not_closed_value') }}</span>
                    @endif
                </td></tr>
                <tr><td class="k">{{ __('recap.pdf.issued') }}</td><td>{{ Format::date(now()->toImmutable()) }}</td></tr>
                <tr><td class="k">{{ __('recap.pdf.currency') }}</td><td>{{ $cur }}</td></tr>
            </table>
        </td>
    </tr></table>

    {{-- Summary band --}}
    <table class="band"><tr>
        <td><div class="k">{{ __('recap.pdf.opening_short') }}</div><div class="v {{ $neg($s['opening']) }}">{{ Format::money($s['opening'], $cur) }}</div></td>
        <td><div class="k">{{ __('recap.pdf.income_short') }}</div><div class="v"><span class="op">+</span> {{ Format::money($s['income'], $cur) }}</div></td>
        <td><div class="k">{{ __('recap.pdf.expenses_short') }}</div><div class="v"><span class="op">−</span> {{ Format::money($s['expenses'], $cur) }}</div></td>
        <td class="closing"><div class="k">{{ __('recap.pdf.closing_short') }}</div><div class="v">{{ Format::money($s['closing'], $cur) }}</div></td>
    </tr></table>
    {{-- First page: main column (summary, spending, attention) and a side
         column (gauges, key figures, goals) to use the whole width. --}}
    <table class="cols" style="margin-top: 16px;"><tr>
        <td style="width: 63%; padding-right: 16px;">
            @if (! empty($d['summary']))
                <div class="glance">
                    <div class="k">{{ __('recap.pdf.glance') }}</div>
                    @foreach ($d['summary'] as $line)<p>{{ $line }}</p>@endforeach
                </div>
            @endif

            <div class="panel-title">{{ __('recap.pdf.top_spending') }}</div>
            @if (empty($d['top']))
                <p class="muted">{{ __('recap.pdf.no_categories') }}</p>
            @else
                <table class="bars">
                    @foreach ($d['top'] as $b)
                        <tr>
                            <td class="bl">{{ $u($b['label']) }}</td>
                            <td><div class="track"><div class="fill" style="width: {{ $b['width'] }}%; background: {{ $b['color'] }};"></div></div></td>
                            <td class="ba">{{ $b['amount'] }}</td>
                        </tr>
                    @endforeach
                </table>
            @endif

            <div class="panel-title">{{ __('recap.pdf.attention') }}</div>
            <table class="alerts">
                @forelse ($d['alerts'] as $a)
                    <tr><td class="dot">!</td><td>{{ $u($a) }}</td></tr>
                @empty
                    <tr><td class="dot ok alt">✓</td><td>{{ __('recap.pdf.nothing') }}</td></tr>
                @endforelse
            </table>
        </td>
        <td class="side">
            @if (! empty($d['gauges']))
                <div class="side-title">{{ __('recap.pdf.dashboard') }}</div>
                <table class="sgauges">
                    @foreach ($d['gauges'] as $g)
                        <tr>
                            <td class="ring">@if ($g['src'])<img src="{{ $g['src'] }}" alt="">@else<span style="font-weight: 700; color: {{ $g['color'] }};">{{ $g['pct'] }} %</span>@endif</td>
                            <td><div class="gl">{{ $g['label'] }}</div><div class="gt">{{ $g['text'] }}</div></td>
                        </tr>
                    @endforeach
                </table>
            @endif

            @if (! empty($d['facts']))
                <div class="side-title" style="margin-top: 14px;">{{ __('recap.pdf.key_figures') }}</div>
                <table class="facts-side">
                    @foreach ($d['facts'] as $f)
                        <tr><td>
                            <div class="fk">{{ $f['label'] }}</div>
                            <div class="fv {{ $f['neg'] ? 'neg' : '' }}">{{ $f['value'] }}</div>
                            @if ($f['sub'])<div class="fs">{{ $f['sub'] }}</div>@endif
                        </td></tr>
                    @endforeach
                </table>
            @endif

            @if (! empty($d['goals']))
                <div class="side-title" style="margin-top: 14px;">{{ __('recap.pdf.goals_short') }}</div>
                @foreach ($d['goals'] as $g)
                    <div class="goal">
                        <table><tr><td class="gn">{{ $u($g['name']) }}</td><td class="num gp">{{ $g['pct'] }} %</td></tr></table>
                        <div class="track"><div class="fill" style="width: {{ max(2, min(100, $g['pct'])) }}%; background: {{ $accent }};"></div></div>
                        <div class="fs">{{ $g['text'] }}</div>
                    </div>
                @endforeach
            @endif
        </td>
    </tr></table>

    {{-- Trend: income and spending month by month (vertical bars) --}}
    @if (! empty($d['trend']))
        <div class="panel-title" style="margin-top: 20px;">{{ __('recap.pdf.trend') }}
            <span class="legend"><span class="sw" style="background: {{ $accent }};"></span> {{ __('recap.pdf.trend_in') }} &nbsp; <span class="sw" style="background: #0F1315;"></span> {{ __('recap.pdf.trend_out') }}</span>
        </div>
        <table class="trend" style="width: {{ round(count($d['trend']) * 100 / 6, 2) }}%;"><tr>
            @foreach ($d['trend'] as $t)
                <td class="{{ $t['current'] ? 'cur' : '' }}" style="width: {{ round(100 / count($d['trend']), 2) }}%;">
                    <table class="pair"><tr>
                        <td class="slot"><div class="val">{{ $t['income_label'] }}</div><div class="bar" style="height: {{ max(2, round($t['income'] * 0.9)) }}px; background: {{ $accent }};"></div></td>
                        <td class="slot"><div class="val">{{ $t['expenses_label'] }}</div><div class="bar" style="height: {{ max(2, round($t['expenses'] * 0.9)) }}px; background: #0F1315;"></div></td>
                    </tr></table>
                    <div class="m">{{ $t['month'] }}</div>
                </td>
            @endforeach
        </tr></table>
    @endif

    {{-- The details start on their own page --}}
    <div class="newpage"></div>
    <div class="detail-title">{{ __('recap.pdf.detail') }}</div>
    @php($n = 0)

    {{-- Plan against actual, for the month only (positive gap = better) --}}
    @php($pl = $r['plan'])
    @php($judge = fn ($g) => $g === null ? '' : (str_starts_with($g, '-') ? 'neg' : ''))
    <h2><span class="n">{{ sprintf('%02d', ++$n) }}</span>{{ __('recap.pdf.statement') }}</h2>
    <table class="grid">
        <thead><tr><th></th><th class="num">{{ __('recap.pdf.planned') }}</th><th class="num">{{ __('recap.pdf.actual') }}</th><th class="num">{{ __('recap.pdf.gap') }}</th></tr></thead>
        <tbody>
            @foreach ([['+', 'recap.mail.income', 'income'], ['−', 'recap.mail.expenses', 'expenses'], ['−', 'recap.mail.savings', 'savings'], ['±', 'recap.mail.other', 'other']] as [$sign, $label, $k])
                <tr><td><span class="muted">{{ $sign }}</span>&nbsp; {{ __($label) }}</td><td class="num">{{ $num($pl[$k]['planned']) }}</td><td class="num">{{ $num($pl[$k]['actual']) }}</td>
                    <td class="num {{ $judge($pl[$k]['gap']) }}">{{ $pl[$k]['gap'] === null ? '' : Format::money($pl[$k]['gap'], $cur, signed: true) }}</td></tr>
            @endforeach
            <tr class="total"><td>=&nbsp; {{ __('recap.pdf.result') }}</td><td class="num">{{ $num($pl['result']['planned']) }}</td><td class="num {{ $neg($pl['result']['actual']) }}">{{ $num($pl['result']['actual']) }}</td>
                <td class="num">{{ Format::money($pl['result']['gap'], $cur, signed: true) }}</td></tr>
        </tbody>
    </table>
    <p class="note">{{ __('recap.pdf.gap_hint') }}@if (Settlement::cents($r['reserve']) !== 0 || Settlement::cents($r['provisions']) !== 0) {{ __('recap.pdf.other_hint') }}@endif</p>

    @if (Settlement::cents($r['provisions']) !== 0 || Settlement::cents($r['provision_release']) !== 0 || Settlement::cents($r['reserve']) !== 0)
        <table class="grid keep" style="margin-top: 8px;"><tbody>
            @if (Settlement::cents($r['provisions']) !== 0)<tr class="sub"><td>{{ __('recap.pdf.provisions') }}</td><td class="num">{{ Format::money($r['provisions'], $cur) }}</td></tr>@endif
            @if (Settlement::cents($r['provision_release']) !== 0)<tr class="sub"><td>{{ __('recap.pdf.provision_release') }}</td><td class="num">{{ Format::money($r['provision_release'], $cur) }}</td></tr>@endif
            <tr><td><strong>{{ __('recap.pdf.reserve') }}</strong></td><td class="num"><strong>{{ Format::money($r['reserve'], $cur) }}</strong></td></tr>
        </tbody></table>
    @endif

    @if ($s['other_parts'] !== [])
        <table class="grid keep" style="margin-top: 8px;">
            <thead><tr><th>{{ __('recap.pdf.other_parts') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($s['other_parts'] as $k => $a)
                    <tr class="sub"><td>{{ __('recap.pdf.parts.'.$k) }}</td><td class="num">{{ Format::money($a, $cur, signed: true) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Balances --}}
    <div class="keep">
        <h2><span class="n">{{ sprintf('%02d', ++$n) }}</span>{{ __('recap.pdf.opening_closing') }}</h2>
        <table class="grid">
            <tbody>
                <tr><td>{{ __('recap.mail.opening') }}</td><td class="num {{ $neg($s['opening']) }}">{{ Format::money($s['opening'], $cur) }}</td></tr>
                <tr><td>{{ __('recap.pdf.month_change') }}</td><td class="num {{ $neg($s['result']) }}">{{ Format::money($s['result'], $cur, signed: true) }}</td></tr>
                <tr class="total"><td>{{ __('recap.mail.closing') }}</td><td class="num {{ $neg($s['closing']) }}">{{ Format::money($s['closing'], $cur) }}</td></tr>
            </tbody>
        </table>
        <p class="note">{{ $r['reconciliation']
            ? __('recap.pdf.reconciled', ['date' => Format::date($r['reconciliation']['on']), 'month' => Format::month(CarbonImmutable::parse($r['reconciliation']['month'].'-01')), 'difference' => Format::money($r['reconciliation']['difference'], $cur, signed: true)])
            : __('recap.pdf.not_reconciled') }}</p>
        <p style="margin-top: 6px;">{{ $r['savings_rate']['actual'] !== null
            ? __('recap.pdf.savings_rate', ['actual' => Format::percent($r['savings_rate']['actual']), 'planned' => $r['savings_rate']['planned'] !== null ? Format::percent($r['savings_rate']['planned']) : '—'])
            : __('recap.pdf.savings_rate_none') }} <span class="muted">{{ __('recap.pdf.savings_rate_note') }}</span></p>
    </div>

    {{-- Spending by category --}}
    <h2><span class="n">{{ sprintf('%02d', ++$n) }}</span>{{ __('recap.pdf.categories') }}</h2>
    @if ($r['categories']->isEmpty())
        <p class="muted">{{ __('recap.pdf.no_categories') }}</p>
    @else
        <table class="grid">
            <thead><tr><th>{{ __('recap.pdf.category') }}</th><th class="num">{{ __('recap.pdf.planned') }}</th><th class="num">{{ __('recap.pdf.actual') }}</th><th class="num">{{ __('recap.pdf.remaining') }}</th><th class="num">{{ __('recap.pdf.used') }}</th><th class="num">{{ __('recap.pdf.status') }}</th></tr></thead>
            <tbody>
                @foreach ($r['categories'] as $c)
                    @php($pill = match ($c->status) { 'exceeded', 'unplanned' => 'bad', 'warning' => 'warn', default => 'ok' })
                    <tr>
                        <td>{{ $u($c->label) }}</td>
                        <td class="num">{{ $num($c->planned) }}</td>
                        <td class="num">{{ $num($c->actual) }}</td>
                        <td class="num {{ $neg($c->remaining) }}">{{ $num($c->remaining) }}</td>
                        <td class="num">{{ $c->usedPct !== null ? Format::percent($c->usedPct) : '—' }}</td>
                        <td class="num"><span class="pill {{ $pill }}">{{ __('finance.status.'.$c->status) }}</span></td>
                    </tr>
                @endforeach
                <tr class="total"><td>{{ __('planning.total') }}</td><td class="num">{{ $num($row->plannedExpenses) }}</td><td class="num">{{ $num($row->actualExpenses) }}</td><td class="num {{ $neg($gap($row->plannedExpenses, $row->actualExpenses)) }}">{{ $num($gap($row->plannedExpenses, $row->actualExpenses)) }}</td><td></td><td></td></tr>
            </tbody>
        </table>
    @endif

    {{-- Previous month --}}
    @if ($r['previous'])
        @php($pm = $r['previous'])
        <div class="keep">
            <h2><span class="n">{{ sprintf('%02d', ++$n) }}</span>{{ __('recap.pdf.previous', ['month' => Format::month(CarbonImmutable::parse($pm['month'].'-01'))]) }}</h2>
            <table class="grid">
                <thead><tr><th></th><th class="num">{{ Format::month(CarbonImmutable::parse($pm['month'].'-01'), true) }}</th><th class="num">{{ Format::month($start, true) }}</th><th class="num">{{ __('recap.pdf.change') }}</th></tr></thead>
                <tbody>
                    @foreach ([['recap.mail.income', 'income', $row->actualIncome], ['recap.mail.expenses', 'expenses', $row->actualExpenses], ['recap.mail.savings', 'savings', $row->actualSavings], ['recap.pdf.result', 'result', $row->actualResult], ['recap.mail.closing', 'closing', $row->actualClosing]] as [$label, $key, $now])
                        <tr><td>{{ __($label) }}</td><td class="num {{ $neg($pm[$key]) }}">{{ $num($pm[$key]) }}</td><td class="num {{ $neg($now) }}">{{ $num($now) }}</td><td class="num">{{ Format::money($gap($now, $pm[$key]), $cur, signed: true) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- By member --}}
    @if (count($r['members']) > 1)
        <div class="keep">
            <h2><span class="n">{{ sprintf('%02d', ++$n) }}</span>{{ __('recap.pdf.members') }}</h2>
            <table class="grid">
                <thead><tr><th>{{ __('recap.pdf.member') }}</th><th class="num">{{ __('finance.actual_income') }}</th><th class="num">{{ __('finance.actual_expenses') }}</th></tr></thead>
                <tbody>
                    @foreach ($r['members'] as $m)
                        <tr><td>{{ $u($m['member']) }}</td><td class="num">{{ $num($m['income']) }}</td><td class="num">{{ $num($m['expenses']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Household settlement --}}
    @if ($r['settlement'])
        <div class="keep">
            <h2><span class="n">{{ sprintf('%02d', ++$n) }}</span>{{ __('recap.pdf.settlement') }}</h2>
            @foreach ($r['settlement']['lines'] as $line)<p>{{ $u($line) }}</p>@endforeach
            @if ($r['settlement']['has_transfers'])
                <p class="note">{{ $r['settlement']['settled'] ? __('recap.pdf.settled') : __('recap.pdf.not_settled') }}</p>
            @endif
        </div>
    @endif

    {{-- Debts --}}
    @if ($r['debts'])
        @php($dt = $r['debts']['totals'])
        <div class="keep">
            <h2><span class="n">{{ sprintf('%02d', ++$n) }}</span>{{ __('recap.pdf.debts', ['date' => Format::date($r['as_of'])]) }}</h2>
            <p>{{ __('recap.pdf.i_owe') }}{{ __('recap.pdf.colon') }} <strong>{{ Format::money($dt['i_owe'], $cur) }}</strong> &nbsp;·&nbsp; {{ __('recap.pdf.owed_to_me') }}{{ __('recap.pdf.colon') }} <strong>{{ Format::money($dt['owed_to_me'], $cur) }}</strong></p>
            <table class="grid" style="margin-top: 4px;">
                <thead><tr><th>{{ __('recap.pdf.who') }}</th><th>{{ __('recap.pdf.direction') }}</th><th class="num">{{ __('recap.pdf.remaining') }}</th><th class="num">{{ __('recap.pdf.due') }}</th></tr></thead>
                <tbody>
                    @foreach ($r['debts']['open'] as $d)
                        <tr><td>{{ $u($d['name']) }}</td><td>{{ $d['i_owe'] ? __('recap.pdf.i_owe') : __('recap.pdf.owed_to_me') }}</td><td class="num">{{ $num($d['remaining']) }}</td>
                            <td class="num {{ $d['overdue'] ? 'neg' : '' }}">{{ $d['due'] ? Format::date($d['due']) : '—' }}{{ $d['overdue'] ? ' · '.__('recap.pdf.overdue') : '' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- Net worth --}}
    @if ($r['net_worth'])
        @php($nw = $r['net_worth'])
        <div class="keep">
            <h2><span class="n">{{ sprintf('%02d', ++$n) }}</span>{{ __('recap.pdf.net_worth') }}</h2>
            <table class="grid">
                <thead><tr><th></th>@if ($nw['before'])<th class="num">{{ Format::month($start->subMonth(), true) }}</th>@endif<th class="num">{{ Format::month($start, true) }}</th>@if ($nw['before'])<th class="num">{{ __('recap.pdf.change') }}</th>@endif</tr></thead>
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
            @if ($nw['last_value'])
                <p class="note">{{ __('recap.pdf.last_value', ['month' => Format::month(CarbonImmutable::parse($nw['last_value'].'-01'))]) }}</p>
            @endif
        </div>
    @endif

    {{-- Goals --}}
    @if ($r['goals'] !== [] || $r['emergency'])
        <div class="keep">
            <h2><span class="n">{{ sprintf('%02d', ++$n) }}</span>{{ __('recap.pdf.goals', ['date' => Format::date($r['as_of'])]) }}</h2>
            @if ($r['emergency'])
                <p>{{ $r['emergency']['months'] !== null
                    ? __('recap.pdf.emergency', ['date' => Format::date($r['as_of']), 'months' => $r['emergency']['months'], 'target' => $r['emergency']['target_months']])
                    : __('recap.pdf.emergency_none', ['date' => Format::date($r['as_of']), 'saved' => Format::money($r['emergency']['saved'], $cur)]) }}</p>
            @endif
            @if ($r['goals'] !== [])
                <table class="grid" style="margin-top: 4px;">
                    <thead><tr><th>{{ __('recap.pdf.goal') }}</th><th class="num">{{ __('recap.pdf.saved') }}</th><th class="num">{{ __('recap.pdf.target') }}</th><th class="num">%</th></tr></thead>
                    <tbody>
                        @foreach ($r['goals'] as $g)
                            <tr><td>{{ $u($g['name']) }}@if ($g['reached']) <span class="pill ok">{{ __('recap.pdf.reached') }}</span>@endif</td><td class="num">{{ $num($g['saved']) }}</td><td class="num">{{ $g['no_target'] ? '—' : $num($g['target']) }}</td><td class="num">{{ $g['no_target'] ? '—' : Format::percent($g['progress']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endif

</body>
</html>
