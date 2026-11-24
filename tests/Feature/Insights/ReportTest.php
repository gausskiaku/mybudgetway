<?php

use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\ReportService;
use App\Modules\Shared\Audit\AuditLog;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-06-15 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Alex']);
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01', 'opening_balance' => '500']);
    $this->partner = addMember($this->ws, 'member', User::factory()->create(['name' => 'Sam']));
    $this->food = makeCategory($this->ws, 'Food');
    $this->fun = makeCategory($this->ws, 'Fun');
    $salary = makeIncomeSource($this->ws);
    foreach (['2027-01', '2027-02', '2027-03', '2027-04', '2027-05'] as $m) {
        planLine($this->ws, $this->food, $m, '600');
        $e = planLine($this->ws, $salary, $m, '3000');
        earn($this->ws, '3000', $m.'-01', $e);
        spend($this->ws, $this->food, '310.25', $m.'-05', $this->owner);
        spend($this->ws, $this->food, '200', $m.'-12', $this->partner);
        spend($this->ws, $this->fun, '99.99', $m.'-20');
    }
    spend($this->ws, $this->fun, '15', '2027-05-21', null, ['description' => '=HYPERLINK("http://evil.test")']);
});

it('case 12 / reports: totals equal the engine output and members add up to actual expenses', function () {
    $report = app(ReportService::class)->build($this->ws->fresh(), '2027-01', '2027-12');
    $engine = engineFor($this->ws, '2027-06-15', '2028-06')->totals('2027-01', '2027-12');

    expect($report['totals'])->toBe($engine)
        ->and($report['totals']['actualExpenses'])->toBe('3066.20')    // 5 × 610.24 + 15
        ->and($report['totals']['actualIncome'])->toBe('15000.00');

    $sum = BigDecimal::zero();
    foreach ($report['members'] as $m) {
        $sum = $sum->plus($m['expenses']);
    }
    expect((string) $sum->toScale(2))->toBe($report['totals']['actualExpenses']);
    expect(collect($report['members'])->pluck('member')->all())->toContain('Alex', 'Sam', __('finance.shared'));
});

it('renders the report page for members and hides it from strangers', function () {
    $this->actingAs($this->partner)->get(route('workspace.reports', [$this->ws, 'from' => '2027-01', 'to' => '2027-06']))
        ->assertOk()->assertSee('Food')->assertSee('Sam');
    $this->actingAs(User::factory()->create())->get(route('workspace.reports', $this->ws))->assertNotFound();
    $this->actingAs(User::factory()->create())->get(route('workspace.reports.export', [$this->ws, 'csv']))->assertNotFound();
});

it('exports transactions as CSV with formula injection neutralised', function () {
    $response = $this->actingAs($this->owner)->get(route('workspace.reports.export', [$this->ws, 'csv', 'from' => '2027-01', 'to' => '2027-12']));
    $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');

    $csv = $response->streamedContent();
    expect($csv)->toContain('310.25')->toContain('Food')
        ->toContain("'=HYPERLINK")
        ->not->toContain(',=HYPERLINK');

    expect(AuditLog::where('action', 'export.csv')->exists())->toBeTrue();
});

it('exports the monthly summary as CSV, an Excel workbook and a PDF', function () {
    $summary = $this->actingAs($this->owner)->get(route('workspace.reports.export', [$this->ws, 'csv', 'type' => 'summary', 'from' => '2027-01', 'to' => '2027-03']));
    expect($summary->streamedContent())->toContain('2027-02')->toContain('3000.00');

    $xlsx = $this->actingAs($this->owner)->get(route('workspace.reports.export', [$this->ws, 'xlsx', 'year' => 2027]));
    $xlsx->assertOk();
    $bytes = $xlsx->streamedContent();
    expect(substr($bytes, 0, 2))->toBe('PK'); // zip container

    $path = tempnam(sys_get_temp_dir(), 'mbw').'.xlsx';
    file_put_contents($path, $bytes);
    $book = IOFactory::load($path);
    expect($book->getSheetCount())->toBe(4)
        ->and((string) $book->getSheet(0)->getCell('E2')->getValue())->toBe('610.24');
    @unlink($path);

    $pdf = $this->actingAs($this->owner)->get(route('workspace.reports.export', [$this->ws, 'pdf', 'year' => 2027]));
    $pdf->assertOk();
    expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF');
});

it('rejects an unknown export format', function () {
    $this->actingAs($this->owner)->get(route('workspace.reports.export', [$this->ws, 'exe']))->assertNotFound();
});
