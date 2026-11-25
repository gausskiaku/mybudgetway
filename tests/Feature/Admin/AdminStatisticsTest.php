<?php

use App\Modules\Admin\Statistics;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\RecurringRule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Admin statistics: counts and rates only, aggregated. Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00'));
    $this->admin = User::factory()->platformAdmin()->create(['locale' => 'fr']);
    $this->owner = User::factory()->create(['locale' => 'en', 'name' => 'Zelda Secretname']);
    $this->ws = workspaceFor($this->owner, ['type' => 'household', 'currency' => 'EUR', 'start_month' => '2026-11-01']);
    // Distinctive amounts and names that must never reach the statistics.
    $cat = makeCategory($this->ws, 'Hiddencategoryname');
    spend($this->ws, $cat, '987654.32', '2026-11-20', null, ['description' => 'Hiddendescription']);
    spend($this->ws, $cat, '13579.24', '2026-11-21');
    makeGoal($this->ws, 'Hiddengoalname', ['target_amount' => '424242.42', 'status' => 'completed']);
    makeFor($this->ws, RecurringRule::class, ['kind' => 'expense', 'category_id' => $cat->id, 'amount' => '777.77', 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => '2026-11-01', 'auto_pay' => true]);
});

it('is for platform admins only', function () {
    $this->get(route('admin.statistics'))->assertRedirect();
    $this->actingAs($this->owner)->get(route('admin.statistics'))->assertNotFound();
    $this->actingAs($this->owner)->get(route('admin.statistics.csv'))->assertNotFound();
});

it('shows counts and rates, with a period selector, and never an amount or a name', function () {
    $html = $this->actingAs($this->admin)->get(route('admin.statistics', ['period' => '30d']))->assertOk()
        ->assertSee('data-testid="stats-period"', false)->assertSee('data-testid="stats-cohorts"', false)
        ->assertSee('Statistiques')->assertSee('Non suivi')
        ->getContent();
    foreach (['987', '654,32', '654.32', '13579', '424242', '777,77', '777.77', 'Hiddencategoryname', 'Hiddendescription', 'Hiddengoalname', 'Secretname'] as $secret) {
        expect($html)->not->toContain($secret);
    }

    $s = app(Statistics::class)->compute('30d');
    expect($s['usage']['transactions'])->toBe(2)
        ->and($s['usage']['goals_completed'])->toBe(1)
        ->and($s['usage']['recurring_rules'])->toBe(1)
        ->and($s['workspaces']['by_type'])->toBe(['household' => 1])
        ->and($s['currencies'])->toBe(['EUR' => 1])
        ->and($s['users']['total'])->toBe(2)
        ->and($s['users']['admins'])->toBe(1);

    foreach (['7d', '90d', '12m'] as $p) {
        $this->get(route('admin.statistics', ['period' => $p]))->assertOk();
    }
});

it('exports the same aggregates as CSV, without amounts or names', function () {
    $csv = $this->actingAs($this->admin)->get(route('admin.statistics.csv', ['period' => '90d']))->assertOk()->streamedContent();
    expect($csv)->toStartWith("section,metric,value\n")->toContain('usage,transactions,2')->toContain('currencies,EUR,1');
    foreach (['987654', '13579', '424242', '777.77', 'Hiddencategoryname', 'Hiddendescription', 'Hiddengoalname', 'Secretname', 'example'] as $secret) {
        expect($csv)->not->toContain($secret);
    }
});

it('records last activity at most every few minutes, one row per active day, without any IP', function () {
    $this->actingAs($this->owner)->get(route('settings'))->assertOk();
    $first = $this->owner->fresh()->last_active_at;
    expect($first)->not->toBeNull()->and(DB::table('user_activity_days')->where('user_id', $this->owner->id)->count())->toBe(1);

    $this->travel(2)->minutes();
    $this->get(route('settings'));
    expect($this->owner->fresh()->last_active_at->equalTo($first))->toBeTrue();   // not rewritten within 5 minutes

    $this->travel(1)->days();
    $this->get(route('settings'));
    expect(DB::table('user_activity_days')->where('user_id', $this->owner->id)->count())->toBe(2)
        ->and(Schema::getColumnListing('user_activity_days'))->toBe(['user_id', 'day']);

    $s = app(Statistics::class)->compute('7d');
    expect($s['active']['dau'])->toBe(1)->and($s['active']['wau'])->toBe(1)
        ->and($s['adoption']['auto_payment']['users'])->toBe(1)->and($s['adoption']['goals']['pct'])->toBe(100.0);
});
