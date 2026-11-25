<?php

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\AllowanceLink;
use App\Modules\Platform\ExchangeRates;
use App\Modules\Platform\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
| Round 4: automatic ECB exchange rates (Frankfurter). All HTTP is faked.
*/

function fakeEcb(): void
{
    Http::fake([
        'api.frankfurter.dev/*' => Http::response(['amount' => 1, 'base' => 'EUR', 'date' => '2026-11-24', 'rates' => ['CAD' => 1.4567, 'USD' => 1.0412, 'GBP' => 0.8321]]),
    ]);
}

it('fetches the daily rates, sending only currency codes', function () {
    fakeEcb();
    expect(app(ExchangeRates::class)->refresh())->toBe(3);

    Http::assertSent(fn (Request $r) => str_starts_with($r->url(), ExchangeRates::PRIMARY) && $r['base'] === 'EUR' && count($r->data()) === 1);
    expect(DB::table('exchange_rates')->where('quote', 'CAD')->value('rate'))->toBe('1.45670000')
        ->and(settings('rates.last_update'))->not->toBe('');
});

it('computes cross rates through EUR, and handles the XOF/XAF peg', function () {
    fakeEcb();
    $rates = app(ExchangeRates::class);
    $rates->refresh();

    expect($rates->rate('EUR', 'CAD'))->toBe(['rate' => '1.45670000', 'date' => '2026-11-24', 'source' => 'ecb'])
        ->and($rates->rate('USD', 'CAD')['rate'])->toBe('1.39905878')          // 1.4567 / 1.0412
        ->and($rates->rate('EUR', 'XOF'))->toBe(['rate' => '655.95700000', 'date' => null, 'source' => 'peg'])
        ->and($rates->rate('XAF', 'XOF')['rate'])->toBe('1.00000000')
        ->and($rates->rate('XOF', 'CAD')['rate'])->toBe('0.00222072');          // 1.4567 / 655.957, half-up at 8 decimals
});

it('falls back to the second address, then to manual mode on timeout', function () {
    Http::fake([
        'api.frankfurter.dev/*' => fn () => throw new ConnectionException('timeout'),
        'api.frankfurter.app/*' => Http::response(['base' => 'EUR', 'date' => '2026-11-24', 'rates' => ['CAD' => 1.45]]),
    ]);
    expect(app(ExchangeRates::class)->refresh())->toBe(1);

    Http::fake(['*' => fn () => throw new ConnectionException('timeout')]);
    expect(app(ExchangeRates::class)->refresh())->toBe(0);   // silent, no exception
});

it('returns nothing for uncovered currencies (manual entry) and when switched off', function () {
    fakeEcb();
    $rates = app(ExchangeRates::class);
    $rates->refresh();
    expect($rates->rate('MAD', 'CAD'))->toBeNull();

    app(Settings::class)->set('features.exchange_rates', false);
    expect($rates->refresh())->toBe(0)->and($rates->rate('EUR', 'CAD'))->toBeNull();
    Http::assertSentCount(1);
});

it('prefills the allowance rate with the ECB rate and its date, still editable', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00'));
    fakeEcb();
    app(ExchangeRates::class)->refresh();

    $owner = User::factory()->create();
    $lea = User::factory()->create(['locale' => 'en']);
    $household = workspaceFor($owner, ['currency' => 'EUR', 'start_month' => '2026-11-01']);
    addMember($household, 'member', $lea);
    workspaceFor($lea, ['type' => 'personal', 'currency' => 'CAD', 'start_month' => '2026-11-01']);
    AllowanceLink::create(['workspace_id' => $household->id, 'category_id' => makeCategory($household, 'Allowance')->id, 'member_id' => $lea->id, 'status' => 'pending', 'exchange_rate' => '1']);

    $this->actingAs($lea)->get(route('allowance-requests'))->assertSee('1.456700')->assertSee('ECB reference rate of Nov 24, 2026');
});

it('lets the admin refresh the rates and see the last update', function () {
    fakeEcb();
    $admin = User::factory()->platformAdmin()->create();
    $this->actingAs($admin)->get(route('admin.system'))->assertSee('data-testid="rates-refresh"', false);
    $this->post(route('admin.system.rates'))->assertSessionHas('toast', __('admin_settings.system.rates_ok', ['count' => 3]));

    $this->artisan('mybudgetway:rates')->assertSuccessful();
});
