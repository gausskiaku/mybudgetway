<?php

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Support\Format;
use Carbon\CarbonImmutable;

/*
| Round 3, findings 10 and 25. Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00:00'));
    $this->owner = User::factory()->create(['locale' => 'en']);
    $this->ws = workspaceFor($this->owner, ['start_month' => '2026-11-01', 'opening_balance' => '3000', 'currency' => 'EUR']);
    $this->leisure = makeCategory($this->ws, 'Leisure');
    $salary = makeIncomeSource($this->ws);
    foreach (['2026-11', '2026-12'] as $m) {
        planLine($this->ws, $this->leisure, $m, '100');
        planLine($this->ws, $salary, $m, '2000');
    }
    spend($this->ws, $this->leisure, '105', '2026-11-05'); // 105 % in November, nothing in December
});

it('finding 10: a category over budget in one month is not "normal" over the period', function () {
    $html = $this->actingAs($this->owner)->get(route('workspace.reports', [$this->ws, 'from' => '2026-11', 'to' => '2026-12']))->assertOk()->getContent();

    // Over the two months: 105 of 200 = 52 %, but November was exceeded.
    preg_match('/data-category-status="'.$this->leisure->id.'"[^>]*>/', $html, $m);
    expect($html)->toContain(__('finance.status.exceeded'))
        ->toContain(__('reports.status_months', ['months' => Format::month('2026-11-01', true)]));
});

it('finding 10: screen and CSV show the same December actual balance', function () {
    $html = $this->actingAs($this->owner)->get(route('workspace.reports', [$this->ws, 'from' => '2026-11', 'to' => '2026-12']))->getContent();
    $csv = $this->actingAs($this->owner)->get(route('workspace.reports.export', [$this->ws, 'csv', 'from' => '2026-11', 'to' => '2026-12', 'type' => 'summary']))->streamedContent();

    $lines = array_map('str_getcsv', array_filter(explode("\n", trim(ltrim($csv, "\xEF\xBB\xBF")))));
    $december = collect($lines)->first(fn ($l) => $l[0] === '2026-12');
    $actualClosing = $december[11];
    expect($actualClosing)->toBe('2895.00')
        ->and($html)->toContain(Format::number($actualClosing))
        ->and($html)->not->toContain('>—</td>');
});

it('finding 25: the PDF export stays small', function () {
    $response = $this->actingAs($this->owner)->get(route('workspace.reports.export', [$this->ws, 'pdf', 'from' => '2026-11', 'to' => '2026-12']));
    $response->assertOk();
    expect(strlen($response->getContent()))->toBeLessThan(150 * 1024);
});
