<?php

use App\Modules\Engine\Result\MonthResult;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\PlanStatus;
use App\Modules\Planning\Models\Category;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Services\WorkspaceService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/*
| Round 3, findings 4, 6, 7, 8, 9. Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00:00'));
});

it('finding 4: the dashboard "why" list ends with an "other differences" line that closes the gap', function () {
    $owner = User::factory()->create(['locale' => 'en']);
    $ws = workspaceFor($owner, ['start_month' => '2026-11-01']);
    $salary = makeIncomeSource($ws);
    planLine($ws, $salary, '2026-11', '2800');
    foreach (['A' => ['900', '1000'], 'B' => ['150', '0'], 'C' => ['80', '0'], 'D' => ['69.50', '0'], 'E' => ['50', '10'], 'F' => ['30', '0']] as $name => [$plan, $spent]) {
        $c = makeCategory($ws, $name);
        planLine($ws, $c, '2026-11', $plan);
        if ($spent !== '0') {
            spend($ws, $c, $spent, '2026-11-10');
        }
    }

    $this->actingAs($owner)->get(route('workspace.dashboard', $ws))->assertOk()
        ->assertSee('data-variance-item="other"', false)->assertSee(__('dashboard.variance.other'));
});

it('finding 6: default categories show in the viewer\'s language until renamed', function () {
    $owner = User::factory()->create(['locale' => 'en']);
    $ws = app(WorkspaceService::class)->create($owner, ['name' => 'Home', 'type' => 'household']);
    $fr = addMember($ws, 'member', User::factory()->create(['locale' => 'fr']));

    $housing = Category::query()->withoutGlobalScopes()->where('workspace_id', $ws->id)->where('system_key', 'housing')->sole();
    $this->actingAs($owner)->get(route('workspace.categories', $ws))->assertSee('Housing')->assertDontSee('Logement');
    $this->actingAs($fr)->get(route('workspace.categories', $ws))->assertSee('Logement')->assertSee('Épicerie');

    // Renamed: the custom name everywhere.
    $this->actingAs($owner)->put(route('workspace.categories.update', [$ws, $housing]), [
        'name' => 'Rent and charges', 'icon' => 'home', 'color' => '#5B9BD5',
    ])->assertSessionHasNoErrors();
    expect($housing->fresh()->system_key)->toBeNull();
    $this->actingAs($fr)->get(route('workspace.categories', $ws))->assertSee('Rent and charges');
});

it('finding 7: currency is asked in onboarding and shown without ambiguity', function () {
    $owner = User::factory()->create(['locale' => 'fr']);
    $ws = workspaceFor($owner, ['start_month' => '2026-11-01', 'currency' => 'CAD']);

    $this->actingAs($owner)->get(route('workspace.onboarding', $ws))->assertSee(__('dashboard.onboarding.currency_q', [], 'fr'))->assertSee('EUR — Euro');
    $this->actingAs($owner)->post(route('workspace.onboarding.store', $ws), ['income_frequency' => 'monthly', 'currency' => 'EUR'])->assertSessionHasNoErrors();
    expect($ws->fresh()->currency)->toBe('EUR');

    app()->setLocale('fr');
    $plain = fn (string $s) => str_replace([' ', ' '], ' ', $s);
    expect($plain(Format::money('1234.5', 'CAD')))->toBe('1 234,50 $ CA')
        ->and($plain(Format::money('1234.5', 'USD')))->toBe('1 234,50 $ US')
        ->and($plain(Format::money('1234.5', 'EUR')))->toBe('1 234,50 €');
    app()->setLocale('en');
    expect(Format::money('1234.5', 'CAD'))->toBe('CA$1,234.50')
        ->and(Format::money('1234.5', 'USD'))->toBe('US$1,234.50')
        ->and(Format::money('-2106.90', 'EUR'))->toBe('−€2,106.90');
});

it('finding 7: changing the currency of a space with amounts needs a confirmation', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner, ['start_month' => '2026-11-01', 'currency' => 'CAD']);
    planLine($ws, makeCategory($ws), '2026-11', '100');
    $payload = ['name' => $ws->name, 'type' => $ws->type, 'color' => $ws->color, 'currency' => 'EUR', 'start_month' => '2026-11', 'opening_balance' => '0', 'warn_pct' => 80, 'exceed_pct' => 100];

    $this->actingAs($owner)->get(route('workspace.settings', $ws))->assertSee(__('workspaces.currency_change_warning'));
    $this->actingAs($owner)->put(route('workspace.settings.update', $ws), $payload)->assertSessionHasErrors('currency');
    expect($ws->fresh()->currency)->toBe('CAD');
    $this->actingAs($owner)->put(route('workspace.settings.update', $ws), $payload + ['currency_confirm' => '1'])->assertSessionHasNoErrors();
    expect($ws->fresh()->currency)->toBe('EUR');
});

it('finding 8: one money parser accepts every usual way of writing an amount', function (string $input, string $expected) {
    expect(Dec::parseUserAmount($input, allowNegative: true, allowZero: true))->toBe($expected);
})->with([
    ['-250,00', '-250.00'],
    ['1 500,00', '1500.00'],
    ["1\u{00A0}500,00", '1500.00'],
    ["1\u{202F}500,5", '1500.50'],
    ['1,234.56', '1234.56'],
    ['1.234,56', '1234.56'],
    ['−42,10', '-42.10'],
    ['12+8+30', '50.00'],
    ['0', '0.00'],
    ['CA$ 12.30', '12.30'],
]);

it('finding 8: "Create workspace" accepts a negative opening balance with a comma', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('workspaces.store'), [
        'name' => 'Trip', 'type' => 'trip', 'color' => Workspace::COLORS[0], 'currency' => 'EUR', 'start_month' => '2026-11', 'opening_balance' => '-250,00',
    ])->assertSessionHasNoErrors();
    expect(Workspace::query()->where('name', 'Trip')->sole()->opening_balance)->toBe('-250.00');

    expect(fn () => Dec::parseUserAmount('abc', allowNegative: true))->toThrow(ValidationException::class);
});

function monthRow(string $period, string $planned, string $actual, string $projected): MonthResult
{
    return new MonthResult('2026-11', $period, false, '0', '0', '0', '0', '0', '0', '0', '0', '0', '0', '0', '0', $planned, '0', $actual, '0', $projected, []);
}

it('finding 9: mid-month the headline compares the projected month end with the plan', function () {
    // Unspent budget makes the actual balance look +1,269 ahead, but the month will end 155.90 below plan.
    $s = PlanStatus::headline(monthRow('current', '1000.00', '2269.00', '844.10'));
    expect($s)->toBe(['basis' => 'projected', 'diff' => '-155.90', 'status' => PlanStatus::BEHIND]);

    expect(PlanStatus::headline(monthRow('past', '1000.00', '1100.00', '1100.00'))['status'])->toBe(PlanStatus::AHEAD)
        ->and(PlanStatus::headline(monthRow('past', '1000.00', '1100.00', '1100.00'))['basis'])->toBe('actual')
        ->and(PlanStatus::headline(monthRow('future', '1000.00', '0', '1000.00'))['status'])->toBe(PlanStatus::ON_PLAN);
});

it('finding 9: the dashboard labels the headline "projected month end vs plan"', function () {
    $owner = User::factory()->create(['locale' => 'en']);
    $ws = workspaceFor($owner, ['start_month' => '2026-11-01']);
    $food = makeCategory($ws, 'Food');
    planLine($ws, $food, '2026-11', '500');
    spend($ws, $food, '600', '2026-11-10');

    $this->actingAs($owner)->get(route('workspace.dashboard', $ws))
        ->assertSee(__('dashboard.projected_vs_plan'))->assertSee('data-status="behind"', false);
});
