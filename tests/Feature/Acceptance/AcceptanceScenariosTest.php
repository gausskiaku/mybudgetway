<?php

use App\Modules\Goals\Models\Goal;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Livewire\QuickAdd;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Workspaces\Mail\WorkspaceInvitationMail;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
| Spec section 28 — acceptance scenarios A to J, end to end through HTTP.
| (D, E, F and G are also covered in detail in the planning, dashboard,
| ledger and engine test files.)
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-15 09:00:00'));
});

it('A: an individual registers, verifies, gets a personal space and manages income, expenses and goals', function () {
    $this->post('/register', registrationPayload(['email' => 'solo@example.test']))->assertRedirect('/app');
    $user = User::firstWhere('email', 'solo@example.test');
    $this->get('/app')->assertRedirect(route('verification.notice'));

    $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]));
    $ws = Workspace::where('owner_id', $user->id)->sole();
    expect($ws->type)->toBe('personal');

    $this->get('/app')->assertRedirect(route('workspace.dashboard', $ws));
    $this->get(route('workspace.dashboard', $ws))->assertOk()->assertSee(__('dashboard.onboarding.card_title'));

    $groceries = Category::query()->withoutGlobalScopes()->where('workspace_id', $ws->id)->orderBy('sort')->get()[3];
    $this->post(route('workspace.onboarding.store', $ws), [
        'income_name' => 'Salary', 'income_amount' => '3200', 'income_frequency' => 'monthly', 'income_date' => '2027-03-01',
        'spend' => [$groceries->public_id => '500'], 'opening_balance' => '250',
    ])->assertRedirect();

    $this->post(route('workspace.transactions.store', $ws), [
        'type' => 'expense', 'amount' => '12+8+30', 'occurred_on' => '2027-03-14', 'category' => $groceries->public_id, 'member' => 'shared',
    ])->assertSessionHasNoErrors();

    $this->post(route('workspace.goals.store', $ws), ['name' => 'Vacation', 'target_amount' => '2000', 'monthly_amount' => '200'])->assertRedirect();

    $m = engineFor($ws, '2027-03-15')->month('2027-03');
    expect($m->plannedIncome)->toBe('3200.00')
        ->and($m->plannedExpenses)->toBe('500.00')
        ->and($m->actualExpenses)->toBe('50.00')
        ->and($m->plannedSavings)->toBe('200.00')
        // 250 + 3200 still expected − max(500, 50) − 200 planned savings
        ->and($m->projectedClosing)->toBe('2750.00');
});

it('B: a user creates a household space and invites a partner; both access the shared budget', function () {
    Mail::fake();
    $alex = User::factory()->create();
    $this->actingAs($alex)->post(route('workspaces.store'), [
        'name' => 'Our home', 'type' => 'household', 'color' => Workspace::COLORS[2], 'currency' => 'CAD',
        'start_month' => '2027-01', 'opening_balance' => '0',
    ]);
    $home = Workspace::where('name', 'Our home')->sole();

    $this->actingAs($alex)->post(route('workspace.invitations.store', $home), ['email' => 'partner@example.test', 'role' => 'member']);
    $token = null;
    Mail::assertSent(WorkspaceInvitationMail::class, function ($m) use (&$token) {
        $token = $m->token;

        return true;
    });

    $partner = User::factory()->create(['email' => 'partner@example.test']);
    $this->actingAs($partner)->post(route('invitations.accept', $token))->assertRedirect(route('workspace.dashboard', $home));

    $this->actingAs($alex)->get(route('workspace.planning', $home))->assertOk();
    $this->actingAs($partner)->get(route('workspace.planning', $home))->assertOk();
    $this->actingAs($partner)->get(route('workspace.transactions', $home))->assertOk();
});

it('C: a user switches between personal and shared spaces without logging out; data stays apart', function () {
    $sam = User::factory()->create();
    $personal = workspaceFor($sam, ['name' => 'Sam personal', 'type' => 'personal', 'start_month' => '2027-01-01']);
    $household = workspaceFor(User::factory()->create(), ['name' => 'Shared home', 'start_month' => '2027-01-01']);
    addMember($household, 'member', $sam);

    spend($personal, makeCategory($personal, 'Hobby'), '77.77', '2027-03-02', null, ['description' => 'Personal only purchase']);
    spend($household, makeCategory($household, 'Groceries'), '55.55', '2027-03-02', null, ['description' => 'Shared purchase']);

    $this->actingAs($sam)->get(route('workspace.transactions', $personal))->assertSee('Personal only purchase')->assertDontSee('Shared purchase');
    $this->actingAs($sam)->get(route('workspace.transactions', $household))->assertSee('Shared purchase')->assertDontSee('Personal only purchase');
    $this->actingAs($sam)->get(route('workspace.dashboard', $household))->assertSee('Sam personal')->assertSee('Shared home');

    expect(engineFor($personal, '2027-03-15')->month('2027-03')->actualExpenses)->toBe('77.77')
        ->and(engineFor($household, '2027-03-15')->month('2027-03')->actualExpenses)->toBe('55.55');
});

it('H: a user can never reach another user\'s space, even with manipulated ids', function () {
    $alice = User::factory()->create();
    $aliceWs = workspaceFor($alice, ['start_month' => '2027-01-01']);
    $aliceTx = spend($aliceWs, makeCategory($aliceWs), '10', '2027-03-01', null, ['created_by' => $alice->id]);
    $aliceGoal = makeGoal($aliceWs);
    $mallory = User::factory()->create();
    $malloryWs = workspaceFor($mallory, ['start_month' => '2027-01-01']);

    // Alice's ids inside Mallory's own workspace URL: not found.
    $this->actingAs($mallory)->put(route('workspace.transactions.update', [$malloryWs, $aliceTx]), ['type' => 'expense', 'amount' => '1', 'occurred_on' => '2027-03-01'])->assertNotFound();
    $this->actingAs($mallory)->delete(route('workspace.transactions.destroy', [$malloryWs, $aliceTx]))->assertNotFound();
    $this->actingAs($mallory)->get(route('workspace.goals.show', [$malloryWs, $aliceGoal]))->assertNotFound();
    $this->actingAs($mallory)->post(route('workspace.goals.movements.store', [$malloryWs, $aliceGoal]), ['type' => 'contribution', 'amount' => '5', 'occurred_on' => '2027-03-01'])->assertNotFound();

    // Every GET route of Alice's workspace: not found.
    foreach (collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'w/{workspace}') && in_array('GET', $r->methods(), true)) as $route) {
        $uri = preg_replace('/\{[^}]+\}/', (string) Str::ulid(), str_replace('{workspace}', $aliceWs->public_id, $route->uri()));
        $this->actingAs($mallory)->get('/'.$uri)->assertNotFound();
    }

    expect($aliceTx->fresh()->amount)->toBe('10.00');
});

it('I: switching language keeps every piece of data and every setting', function () {
    $user = User::factory()->create(['locale' => 'en', 'theme' => 'light', 'planning_view' => 'annual']);
    $ws = workspaceFor($user, ['start_month' => '2027-01-01']);
    $food = makeCategory($ws, 'Food');
    planLine($ws, $food, '2027-03', '400');
    $before = engineFor($ws, '2027-03-15')->month('2027-03');

    $this->actingAs($user)->post(route('locale.switch', 'fr'));
    $this->actingAs($user)->get(route('workspace.planning', $ws))->assertOk()->assertSee('Planification');
    $this->actingAs($user)->post(route('locale.switch', 'en'));

    $user->refresh();
    expect($user->theme)->toBe('light')->and($user->planning_view)->toBe('annual')->and($user->locale)->toBe('en')
        ->and(engineFor($ws, '2027-03-15')->month('2027-03')->plannedExpenses)->toBe($before->plannedExpenses);
});

it('J: on a phone, the overview shows where I stand and an expense takes a few steps', function () {
    $user = User::factory()->create();
    $ws = workspaceFor($user, ['start_month' => '2027-01-01']);
    $food = makeCategory($ws, 'Food');
    planLine($ws, $food, '2027-03', '400');

    $html = $this->actingAs($user)->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)')
        ->get(route('workspace.dashboard', $ws))->assertOk()->getContent();

    expect($html)->toContain('name="viewport"')
        ->toContain('data-testid="quick-add-button"')       // big + in the bottom bar
        ->toContain('data-testid="workspace-pill"')         // current space always visible
        ->toContain(__('dashboard.projected_end', ['month' => 'March 2027']));

    // Amount → category → save: three interactions, everything else preset.
    $this->actingAs($user);
    Livewire::test(QuickAdd::class, ['workspace' => $ws])
        ->set('amount', '18.40')
        ->set('category', $food->public_id)
        ->call('save')
        ->assertHasNoErrors();

    expect(Transaction::query()->withoutGlobalScopes()->sole()->occurred_on->toDateString())->toBe('2027-03-15');
});

it('authorization sweep: members without plan rights get 403 on every plan-changing action', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner, ['start_month' => '2027-01-01', 'members_can_edit_plan' => false]);
    $member = addMember($ws, 'member');
    $cat = makeCategory($ws);
    $goal = makeGoal($ws);
    $source = makeIncomeSource($ws);

    $calls = [
        ['put', route('workspace.planning.line', $ws), ['target_type' => 'category', 'target' => $cat->public_id, 'month' => '2027-03', 'amount' => '1', 'scope' => 'month']],
        ['put', route('workspace.planning.annual', $ws), ['cells' => ['x' => ['type' => 'category', 'target' => $cat->public_id, 'month' => '2027-03', 'amount' => '1']]]],
        ['post', route('workspace.planning.copy-month', $ws), ['from' => '2027-02', 'to' => '2027-03']],
        ['post', route('workspace.planning.copy-year', $ws), ['year' => 2028]],
        ['post', route('workspace.planning.close', $ws), ['month' => '2027-02']],
        ['post', route('workspace.planning.adjustments.store', $ws), ['month' => '2027-03', 'amount' => '1', 'reason' => 'x']],
        ['post', route('workspace.categories.store', $ws), ['name' => 'X', 'kind' => 'expense', 'icon' => 'cart', 'color' => Category::COLORS[0]]],
        ['put', route('workspace.categories.update', [$ws, $cat]), ['name' => 'X', 'icon' => 'cart', 'color' => Category::COLORS[0]]],
        ['post', route('workspace.categories.archive', [$ws, $cat]), []],
        ['post', route('workspace.income.store', $ws), ['name' => 'X', 'frequency' => 'irregular']],
        ['put', route('workspace.income.update', [$ws, $source]), ['name' => 'X']],
        ['post', route('workspace.recurring.store', $ws), ['kind' => 'expense', 'target' => $cat->public_id, 'amount' => '1', 'frequency' => 'monthly', 'anchor_date' => '2027-03-01']],
        ['post', route('workspace.goals.store', $ws), ['name' => 'X', 'target_amount' => '10']],
        ['put', route('workspace.goals.update', [$ws, $goal]), ['name' => 'X', 'target_amount' => '10']],
        ['post', route('workspace.goals.status', [$ws, $goal]), ['status' => 'paused']],
        ['post', route('workspace.goals.items.store', [$ws, $goal]), ['name' => 'X', 'planned_amount' => '1']],
        ['post', route('workspace.whatif.store', $ws), ['name' => 'X', 'start_month' => '2027-03', 'horizon_months' => 12]],
        ['get', route('workspace.onboarding', $ws), []],
        ['put', route('workspace.settings.update', $ws), ['name' => 'X']],
        ['delete', route('workspace.destroy', $ws), ['confirm_name' => $ws->name]],
    ];

    foreach ($calls as [$method, $url, $data]) {
        $this->actingAs($member)->{$method}($url, $data)->assertForbidden();
    }

    // Recording money is still allowed for every member.
    $this->actingAs($member)->post(route('workspace.transactions.store', $ws), ['type' => 'expense', 'amount' => '5', 'occurred_on' => '2027-03-02', 'category' => $cat->public_id, 'member' => 'shared'])->assertSessionHasNoErrors();
    $this->actingAs($member)->post(route('workspace.goals.movements.store', [$ws, $goal]), ['type' => 'contribution', 'amount' => '5', 'occurred_on' => '2027-03-02'])->assertSessionHasNoErrors();
    expect(Goal::query()->withoutGlobalScopes()->find($goal->id)->name)->not->toBe('X')
        ->and(IncomeSource::query()->withoutGlobalScopes()->count())->toBe(1);
});
