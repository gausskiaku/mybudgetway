<?php

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\AllowanceLink;
use App\Modules\Planning\Services\AllowanceService;
use App\Modules\Platform\ExchangeRates;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

/*
| Congolese franc and the manual exchange rate (currencies the ECB does not publish).
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00:00'));
    Http::fake(['*' => Http::response(['amount' => 1, 'base' => 'EUR', 'date' => '2027-03-09', 'rates' => ['CAD' => 1.5, 'USD' => 1.1]])]);
    app(ExchangeRates::class)->refresh();
});

it('offers the Congolese franc, written FC', function () {
    expect(Workspace::CURRENCIES)->toContain('CDF')
        ->and(Format::money('2850.5', 'CDF'))->toContain('FC')->not->toContain('CDF')
        ->and(ExchangeRates::hasAutomatic('CDF'))->toBeFalse()
        ->and(ExchangeRates::hasAutomatic('MAD'))->toBeFalse()
        ->and(ExchangeRates::hasAutomatic('USD'))->toBeTrue()
        ->and(ExchangeRates::hasAutomatic('XOF'))->toBeTrue()
        ->and(ExchangeRates::hasAutomatic('EUR'))->toBeTrue();

    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('workspaces.store'), [
        'name' => 'Kinshasa', 'type' => 'personal', 'color' => Workspace::COLORS[0], 'currency' => 'CDF', 'start_month' => '2027-03', 'opening_balance' => '0',
    ])->assertSessionHasNoErrors();
    expect(Workspace::query()->where('name', 'Kinshasa')->value('currency'))->toBe('CDF');
});

it('lets the owner of a CDF space enter a manual rate, with its date and a reminder after 30 days', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner, ['currency' => 'CDF']);

    $this->actingAs($owner)->get(route('workspace.settings', $ws))->assertOk()->assertSee('data-testid="manual-rate"', false);
    $this->actingAs($owner)->put(route('workspace.settings.rate', $ws), ['manual_rate_currency' => 'USD', 'manual_rate' => '0'])->assertSessionHasErrors('manual_rate');
    $this->actingAs($owner)->put(route('workspace.settings.rate', $ws), ['manual_rate_currency' => 'USD', 'manual_rate' => 'abc'])->assertSessionHasErrors('manual_rate');
    $this->actingAs($owner)->put(route('workspace.settings.rate', $ws), ['manual_rate_currency' => 'USD', 'manual_rate' => '2 850,5'])->assertSessionHasNoErrors();

    $ws->refresh();
    expect($ws->manual_rate)->toBe('2850.500000')->and($ws->manualRateFor('USD'))->toBe(['rate' => '2850.500000', 'date' => '2027-03-10', 'stale' => false])
        ->and($ws->manualRateFor('EUR'))->toBeNull();
    $this->actingAs($owner)->get(route('workspace.settings', $ws))->assertSee('data-testid="manual-rate-current"', false)->assertDontSee('data-testid="manual-rate-stale"', false);

    $this->travelTo(CarbonImmutable::parse('2027-04-15 10:00:00'));
    expect($ws->fresh()->manualRateFor('USD')['stale'])->toBeTrue();
    $this->actingAs($owner)->get(route('workspace.settings', $ws))->assertSee('data-testid="manual-rate-stale"', false);

    // Only the owner of the space manages its rate.
    $member = addMember($ws, 'admin');
    $this->actingAs($member)->put(route('workspace.settings.rate', $ws), ['manual_rate_currency' => 'USD', 'manual_rate' => '1'])->assertForbidden();
});

it('has no manual rate for currencies with an automatic rate', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner, ['currency' => 'EUR']);
    $this->actingAs($owner)->get(route('workspace.settings', $ws))->assertOk()->assertDontSee('data-testid="manual-rate"', false);
    $this->actingAs($owner)->put(route('workspace.settings.rate', $ws), ['manual_rate_currency' => 'USD', 'manual_rate' => '2'])->assertNotFound();
});

it('converts automatically with the ECB when it can, with the manual rate otherwise', function () {
    $owner = User::factory()->create();
    $lea = User::factory()->create(['locale' => 'en']);
    $household = workspaceFor($owner, ['currency' => 'USD', 'start_month' => '2027-03-01']);
    addMember($household, 'member', $lea);
    $personal = workspaceFor($lea, ['type' => 'personal', 'currency' => 'CDF', 'start_month' => '2027-03-01']);
    AllowanceLink::create(['workspace_id' => $household->id, 'category_id' => makeCategory($household, 'Allowance')->id, 'member_id' => $lea->id, 'status' => 'pending', 'exchange_rate' => '1']);

    // Neither ECB nor manual rate: clear message, the person types it.
    $this->actingAs($lea)->get(route('allowance-requests'))->assertOk()->assertSee('data-testid="rate-warning-manual"', false)->assertDontSee('2850.000000');

    $personal->forceFill(['manual_rate' => '2850', 'manual_rate_currency' => 'USD', 'manual_rate_on' => '2027-03-01'])->save();
    $this->actingAs($lea)->get(route('allowance-requests'))->assertSee('2850.000000')->assertSee('Manual rate of');

    // A household in EUR and a personal space in USD: the ECB rate, no manual rate involved.
    $eur = workspaceFor($owner, ['currency' => 'EUR', 'start_month' => '2027-03-01']);
    addMember($eur, 'member', $other = User::factory()->create(['locale' => 'en']));
    workspaceFor($other, ['type' => 'personal', 'currency' => 'USD', 'start_month' => '2027-03-01']);
    AllowanceLink::create(['workspace_id' => $eur->id, 'category_id' => makeCategory($eur, 'Allowance')->id, 'member_id' => $other->id, 'status' => 'pending', 'exchange_rate' => '1']);
    $this->actingAs($other)->get(route('allowance-requests'))->assertSee('1.100000')->assertSee('ECB reference rate');
});

it('uses the household manual rate the other way round (1 USD = 2850 CDF → 1 CDF = 0.0003508772 USD, exact to the cent)', function () {
    $owner = User::factory()->create();
    $lea = User::factory()->create(['locale' => 'en']);
    $household = workspaceFor($owner, ['currency' => 'CDF', 'start_month' => '2027-03-01', 'type' => 'household']);
    $household->forceFill(['manual_rate' => '2850', 'manual_rate_currency' => 'USD', 'manual_rate_on' => '2027-03-01'])->save();
    addMember($household, 'member', $lea);
    workspaceFor($lea, ['type' => 'personal', 'currency' => 'USD', 'start_month' => '2027-03-01']);
    AllowanceLink::create(['workspace_id' => $household->id, 'category_id' => makeCategory($household, 'Allowance')->id, 'member_id' => $lea->id, 'status' => 'pending', 'exchange_rate' => '1']);

    $this->actingAs($lea)->get(route('allowance-requests'))->assertSee('0.0003508772');
    // 1 425 000 FC → exactly 500.00 USD.
    expect(AllowanceService::toPersonal('1425000.00', '0.0003508772'))->toBe('500.00');
});
