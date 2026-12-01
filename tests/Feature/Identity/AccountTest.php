<?php

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Shared\Audit\AuditLog;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00:00'));
});

it('refuses to delete an account that owns a shared workspace', function () {
    $user = User::factory()->create();
    $shared = workspaceFor($user, ['name' => 'Family']);
    addMember($shared);

    $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'password-123', 'confirm' => '1'])
        ->assertSessionHasErrors('account');
    expect(User::whereKey($user->id)->exists())->toBeTrue();
});

it('requires the password and an explicit confirmation', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'wrong', 'confirm' => '1'])->assertSessionHasErrors('password');
    $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'password-123'])->assertSessionHasErrors('confirm');
    expect(User::whereKey($user->id)->exists())->toBeTrue();
});

it('deletes the account: leaves shared spaces, erases personal spaces after 30 days', function () {
    $user = User::factory()->create(['email' => 'leaving@example.test']);
    $personal = workspaceFor($user, ['name' => 'Mine', 'start_month' => '2027-01-01']);
    spend($personal, makeCategory($personal), '42.00', '2027-03-01');
    $other = User::factory()->create();
    $household = workspaceFor($other, ['start_month' => '2027-01-01']);
    addMember($household, 'member', $user);
    $kept = spend($household, makeCategory($household), '10.00', '2027-03-01', $user, ['created_by' => $user->id]);

    $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'password-123', 'confirm' => '1'])
        ->assertSessionHasNoErrors()->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh()->isPendingDeletion())->toBeTrue('account not disabled');
    expect(Workspace::whereKey($personal->id)->exists())->toBeFalse('workspace not deleted');
    expect(true)->toBeTrue()
        ->and(Workspace::withTrashed()->whereKey($personal->id)->exists())->toBeTrue()
        ->and($other->isMemberOf($household))->toBeTrue()
        ->and($user->fresh()->isMemberOf($household))->toBeFalse()
        ->and(SecurityEvent::where('type', SecurityEvent::ACCOUNT_DELETED)->exists())->toBeTrue();

    // Logging in only offers to restore the account (see Round9AccountTest).
    $this->post('/login', ['email' => 'leaving@example.test', 'password' => 'password-123'])->assertRedirect(route('account.restore'));
    $this->assertGuest();

    // Not purged before 30 days, purged after.
    $this->artisan('mybudgetway:purge')->assertSuccessful();
    expect(Workspace::withTrashed()->whereKey($personal->id)->exists())->toBeTrue();

    $this->travel(31)->days();
    $this->artisan('mybudgetway:purge')->assertSuccessful();
    expect(Workspace::withTrashed()->whereKey($personal->id)->exists())->toBeFalse()
        // Shared history stays, attributed to an anonymous former member.
        ->and(User::find($user->id)->email)->toStartWith('erased-')
        ->and(User::find($user->id)->name)->toContain('Ancien membre')
        ->and(User::where('email', 'leaving@example.test')->exists())->toBeFalse()
        ->and(Transaction::query()->withoutGlobalScopes()->find($kept->id)->member_id)->toBe($user->id)
        ->and(Transaction::query()->withoutGlobalScopes()->where('workspace_id', $personal->id)->count())->toBe(0);
});

it('exports all of my data as an Excel workbook', function () {
    $user = User::factory()->create();
    $ws = workspaceFor($user, ['name' => 'Mine', 'start_month' => '2027-01-01']);
    spend($ws, makeCategory($ws, 'Food'), '42.00', '2027-03-01', null, ['description' => 'Bakery']);

    $response = $this->actingAs($user)->get(route('account.export'));
    $response->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'mbw').'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $book = IOFactory::load($path);
    @unlink($path);

    expect($book->getSheetCount())->toBe(5) // profile + plan, transactions, goals, debts
        ->and($book->getSheet(0)->getCell('B2')->getValue())->toBe($user->email)
        ->and($book->getSheet(2)->getCell('F2')->getValue())->toBe('Bakery');
});

it('shows the activity log to owners and admins without amounts or descriptions', function () {
    $owner = User::factory()->create(['locale' => 'en']);
    $ws = workspaceFor($owner, ['start_month' => '2027-01-01']);
    $member = addMember($ws, 'member');

    $this->actingAs($owner)->post(route('workspace.transactions.store', $ws), [
        'type' => 'expense', 'amount' => '987.65', 'occurred_on' => '2027-03-02', 'category' => makeCategory($ws)->public_id,
        'description' => 'Very private purchase', 'member' => 'shared',
    ]);

    $html = $this->actingAs($owner)->get(route('workspace.activity', $ws))->assertOk()->getContent();
    expect($html)->toContain('added an expense in Groceries')->not->toContain('transaction.created')
        ->not->toContain('987.65')->not->toContain('Very private purchase');

    $this->actingAs($member)->get(route('workspace.activity', $ws))->assertForbidden();
    expect(json_encode(AuditLog::all()))->not->toContain('987.65')->not->toContain('Very private');
});

it('scenario H: the platform admin cannot browse transactions or amounts', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner, ['name' => 'Private household', 'start_month' => '2027-01-01']);
    spend($ws, makeCategory($ws, 'Secret category'), '4321.09', '2027-03-01', null, ['description' => 'Hidden purchase']);
    $admin = User::factory()->platformAdmin()->create();

    foreach (['/admin', '/admin/users', '/admin/workspaces', '/admin/security'] as $url) {
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertDontSee('4321')->assertDontSee('Hidden purchase')->assertDontSee('Secret category');
    }
    foreach (['workspace.transactions', 'workspace.reports', 'workspace.planning', 'workspace.goals'] as $route) {
        $this->actingAs($admin)->get(route($route, $ws))->assertNotFound();
    }
    $this->actingAs($admin)->get(route('workspace.reports.export', [$ws, 'csv']))->assertNotFound();
});

it('never writes amounts or descriptions to the application log', function () {
    $log = storage_path('logs/laravel.log');
    $before = is_file($log) ? filesize($log) : 0;

    $owner = User::factory()->create();
    $ws = workspaceFor($owner, ['start_month' => '2027-01-01']);
    $this->actingAs($owner)->post(route('workspace.transactions.store', $ws), [
        'type' => 'expense', 'amount' => '55511.77', 'occurred_on' => '2027-03-02', 'category' => makeCategory($ws)->public_id,
        'description' => 'ZZ-UNIQUE-DESCRIPTION', 'member' => 'shared',
    ]);
    // A failing request (validation) must not log its body either.
    $this->actingAs($owner)->post(route('workspace.transactions.store', $ws), ['type' => 'expense', 'amount' => 'ZZ-BAD-55511']);

    $added = is_file($log) ? (string) file_get_contents($log, false, null, $before) : '';
    expect($added)->not->toContain('55511')->not->toContain('ZZ-UNIQUE-DESCRIPTION');
});
