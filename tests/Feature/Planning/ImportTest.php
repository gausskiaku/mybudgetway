<?php

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\ImportBatch;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-04-10 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Alex']);
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01']);
    $this->food = makeCategory($this->ws, 'Food');
});

/** Invented planning grid: categories in rows, months (no year) in columns, a total row. */
function planningXlsx(): UploadedFile
{
    $book = new Spreadsheet;
    $s = $book->getActiveSheet();
    $s->fromArray([
        ['Budget', null, null, null],
        ['Catégorie', 'janv.', 'févr.', 'mars'],
        ['Food', 900, 950.5, 1000],
        ['Car insurance', 0, 0, 1200],
        ['Phone', '45,99', '45,99', '45,99'],
        ['Total', 945.99, 996.49, 2245.99],
    ]);
    $path = tempnam(sys_get_temp_dir(), 'mbw').'.xlsx';
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, 'plan.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/** Invented spending table in the CSV template layout. */
function spendingCsv(): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'mbw').'.csv';
    file_put_contents($path, "Mois;Catégorie;Membre;Montant\n2027-01;Food;Alex;310,25\n2027-01;Food;Sam;200\n2027-01;Food;Alex;10\n2027-02;Pets;;55.50\n2026-12;Food;Alex;99\n");

    return new UploadedFile($path, 'spending.csv', 'text/csv', null, true);
}

it('imports a planning grid with category matching, then undoes it completely', function () {
    planLine($this->ws, $this->food, '2027-02', '700'); // existing value, restored on undo

    $this->actingAs($this->owner)->post(route('workspace.import.store', $this->ws), ['file' => planningXlsx(), 'kind' => 'plan', 'year' => 2027])
        ->assertRedirect();
    $batch = ImportBatch::query()->withoutGlobalScopes()->sole();
    expect($batch->status)->toBe('preview')
        ->and($batch->summary['layout'])->toBe('grid')
        ->and($batch->summary['labels'])->toBe(3)       // Total row skipped
        ->and($batch->summary['months'])->toBe(3);

    $this->actingAs($this->owner)->get(route('workspace.import.show', [$this->ws, $batch]))
        ->assertOk()->assertSee('Car insurance')->assertSee('Phone');

    // Nothing written before confirmation.
    expect(engineFor($this->ws, '2027-04-10')->month('2027-01')->plannedExpenses)->toBe('0.00');

    $this->actingAs($this->owner)->post(route('workspace.import.confirm', [$this->ws, $batch]), [
        'mapping' => ['Food' => $this->food->public_id, 'Car insurance' => 'new', 'Phone' => 'skip'],
        'confirm' => '1',
    ])->assertRedirect(route('workspace.import', $this->ws));

    $r = engineFor($this->ws, '2027-04-10');
    expect($r->month('2027-01')->plannedExpenses)->toBe('900.00')
        ->and($r->month('2027-02')->plannedExpenses)->toBe('950.50')
        ->and($r->month('2027-03')->plannedExpenses)->toBe('2200.00')
        ->and(Category::query()->withoutGlobalScopes()->where('name', 'Car insurance')->exists())->toBeTrue()
        ->and(Category::query()->withoutGlobalScopes()->where('name', 'Phone')->exists())->toBeFalse();

    $this->actingAs($this->owner)->post(route('workspace.import.undo', [$this->ws, $batch]))->assertRedirect();

    $r = engineFor($this->ws, '2027-04-10');
    expect($r->month('2027-01')->plannedExpenses)->toBe('0.00')
        ->and($r->month('2027-02')->plannedExpenses)->toBe('700.00')   // previous value restored
        ->and($r->month('2027-03')->plannedExpenses)->toBe('0.00')
        ->and(Category::query()->withoutGlobalScopes()->where('name', 'Car insurance')->exists())->toBeFalse()
        ->and($batch->fresh()->status)->toBe('undone');
});

it('imports past spending as one summary transaction per category, member and month', function () {
    $sam = addMember($this->ws, 'member', User::factory()->create(['name' => 'Sam']));

    $this->actingAs($this->owner)->post(route('workspace.import.store', $this->ws), ['file' => spendingCsv(), 'kind' => 'actual', 'year' => 2027])->assertRedirect();
    $batch = ImportBatch::query()->withoutGlobalScopes()->sole();
    expect($batch->summary['layout'])->toBe('table')->and($batch->summary['before_start'])->toBe(1);

    $this->actingAs($this->owner)->get(route('workspace.import.show', [$this->ws, $batch]))->assertOk()->assertSee('Sam')->assertSee('Pets');

    $this->actingAs($this->owner)->post(route('workspace.import.confirm', [$this->ws, $batch]), [
        'mapping' => ['Food' => $this->food->public_id, 'Pets' => 'new'],
        'members' => ['Alex' => $this->owner->public_id, 'Sam' => $sam->public_id],
        'confirm' => '1',
    ])->assertSessionHasNoErrors();

    $txs = Transaction::query()->withoutGlobalScopes()->orderBy('id')->get();
    expect($txs)->toHaveCount(3)
        ->and($txs->firstWhere('member_id', $this->owner->id)->amount)->toBe('320.25')   // 310.25 + 10 combined
        ->and($txs->firstWhere('member_id', $sam->id)->amount)->toBe('200.00')
        ->and($txs->every(fn ($t) => $t->description === __('import.imported_description') && $t->import_batch_id === $batch->id))->toBeTrue()
        ->and(engineFor($this->ws, '2027-04-10')->month('2027-01')->actualExpenses)->toBe('520.25');

    $this->actingAs($this->owner)->post(route('workspace.import.undo', [$this->ws, $batch]));
    expect(Transaction::withTrashed()->withoutGlobalScopes()->count())->toBe(0)
        ->and(engineFor($this->ws, '2027-04-10')->month('2027-01')->actualExpenses)->toBe('0.00');
});

it('validates the file type and size', function () {
    $this->actingAs($this->owner)->post(route('workspace.import.store', $this->ws), [
        'file' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php'), 'kind' => 'plan', 'year' => 2027,
    ])->assertSessionHasErrors('file');

    $this->actingAs($this->owner)->post(route('workspace.import.store', $this->ws), [
        'file' => UploadedFile::fake()->create('big.csv', 5000, 'text/csv'), 'kind' => 'plan', 'year' => 2027,
    ])->assertSessionHasErrors('file');

    $empty = tempnam(sys_get_temp_dir(), 'mbw').'.csv';
    file_put_contents($empty, "hello;world\nfoo;bar\n");
    $this->actingAs($this->owner)->post(route('workspace.import.store', $this->ws), [
        'file' => new UploadedFile($empty, 'nothing.csv', 'text/csv', null, true), 'kind' => 'plan', 'year' => 2027,
    ])->assertSessionHasErrors('file');

    expect(ImportBatch::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('cannot confirm twice, and stores parsed rows encrypted', function () {
    $this->actingAs($this->owner)->post(route('workspace.import.store', $this->ws), ['file' => planningXlsx(), 'kind' => 'plan', 'year' => 2027]);
    $batch = ImportBatch::query()->withoutGlobalScopes()->sole();

    $raw = DB::table('import_batches')->value('payload');
    expect($raw)->not->toContain('Car insurance')->not->toContain('950');

    $payload = ['mapping' => ['Food' => $this->food->public_id], 'confirm' => '1'];
    $this->actingAs($this->owner)->post(route('workspace.import.confirm', [$this->ws, $batch]), $payload)->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('workspace.import.confirm', [$this->ws, $batch]), $payload)->assertSessionHasErrors('batch');
});

it('keeps imports inside their workspace and for plan editors only', function () {
    $this->actingAs($this->owner)->post(route('workspace.import.store', $this->ws), ['file' => planningXlsx(), 'kind' => 'plan', 'year' => 2027]);
    $batch = ImportBatch::query()->withoutGlobalScopes()->sole();

    $stranger = User::factory()->create();
    $strangerWs = workspaceFor($stranger);
    $this->actingAs($stranger)->get(route('workspace.import.show', [$strangerWs, $batch]))->assertNotFound();
    $this->actingAs($stranger)->post(route('workspace.import.confirm', [$strangerWs, $batch]), ['confirm' => '1'])->assertNotFound();

    $this->ws->update(['members_can_edit_plan' => false]);
    $member = addMember($this->ws, 'member');
    $this->actingAs($member)->get(route('workspace.import', $this->ws))->assertForbidden();
    $this->actingAs($member)->post(route('workspace.import.store', $this->ws), ['file' => planningXlsx(), 'kind' => 'plan', 'year' => 2027])->assertForbidden();
});

it('never writes cell contents to the log', function () {
    $log = storage_path('logs/laravel.log');
    $before = is_file($log) ? filesize($log) : 0;

    $this->actingAs($this->owner)->post(route('workspace.import.store', $this->ws), ['file' => planningXlsx(), 'kind' => 'plan', 'year' => 2027]);

    $added = is_file($log) ? (string) file_get_contents($log, false, null, $before) : '';
    expect($added)->not->toContain('Car insurance')->not->toContain('950.5');
});

it('offers CSV templates that the importer reads back', function () {
    $csv = $this->actingAs($this->owner)->get(route('workspace.import.template', [$this->ws, 'kind' => 'plan']))->assertOk()->streamedContent();
    expect($csv)->toContain('Month')->toContain('Food'); // this space's own category (finding 14)

    $path = tempnam(sys_get_temp_dir(), 'mbw').'.csv';
    file_put_contents($path, str_replace((string) now()->year, '2027', $csv));
    $this->actingAs($this->owner)->post(route('workspace.import.store', $this->ws), [
        'file' => new UploadedFile($path, 'template.csv', 'text/csv', null, true), 'kind' => 'plan', 'year' => 2027,
    ])->assertSessionHasNoErrors();
    expect(ImportBatch::query()->withoutGlobalScopes()->sole()->summary['rows'])->toBe(3);
});
