<?php

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\AllowanceLink;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Notifications\AllowanceProposed;
use App\Modules\Planning\Services\AllowanceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/*
| Round 3, findings 1 (consent) and 2 (currency). Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Owner']);
    $this->noah = User::factory()->create(['name' => 'Noah']);
    $this->lea = User::factory()->create(['name' => 'Lea', 'locale' => 'en']);
    $this->household = workspaceFor($this->owner, ['name' => 'Home', 'start_month' => '2027-01-01']);
    addMember($this->household, 'member', $this->noah);
    addMember($this->household, 'member', $this->lea);
    $this->leaPersonal = workspaceFor($this->lea, ['name' => 'Lea personal', 'type' => 'personal', 'start_month' => '2027-01-01']);
    $this->cat = makeCategory($this->household, 'Personal allowance', ['icon' => 'wallet']);
});

function personalRows($test): array
{
    return [
        IncomeSource::query()->withoutGlobalScopes()->where('workspace_id', $test->leaPersonal->id)->count(),
        PlanEntry::query()->withoutGlobalScopes()->where('workspace_id', $test->leaPersonal->id)->count(),
        Transaction::query()->withoutGlobalScopes()->where('workspace_id', $test->leaPersonal->id)->count(),
    ];
}

it('finding 1: a plain member cannot propose a link for another member', function () {
    $this->actingAs($this->noah)->post(route('workspace.allowances.store', $this->household), [
        'member' => $this->lea->public_id, 'category' => $this->cat->public_id,
    ])->assertForbidden();

    expect(AllowanceLink::count())->toBe(0)->and(personalRows($this))->toBe([0, 0, 0]);

    // The form only offers the member themself.
    $html = $this->actingAs($this->noah)->get(route('workspace.allowances', $this->household))->getContent();
    preg_match('/<select id="al_member".*?<\/select>/s', $html, $m);
    expect($m[0])->toContain($this->noah->public_id)->not->toContain($this->lea->public_id);
});

it('finding 1: nothing is written in the personal space until the member accepts', function () {
    Notification::fake();

    $this->actingAs($this->owner)->post(route('workspace.allowances.store', $this->household), [
        'member' => $this->lea->public_id, 'category' => $this->cat->public_id,
    ])->assertSessionHasNoErrors();
    $link = AllowanceLink::sole();
    expect($link->status)->toBe(AllowanceLink::PENDING);
    Notification::assertSentTo($this->lea, AllowanceProposed::class);

    $this->actingAs($this->owner)->put(route('workspace.allowances.plan', [$this->household, $link->public_id]), ['month' => '2027-03', 'amount' => '300', 'scope' => 'forward']);
    spend($this->household, $this->cat, '300', '2027-03-02', $this->lea);
    expect(personalRows($this))->toBe([0, 0, 0]);

    // Nobody else can accept for Lea.
    $this->actingAs($this->owner)->post(route('allowance-requests.accept', $link->public_id), ['personal' => $this->leaPersonal->public_id])->assertNotFound();
    expect(personalRows($this))->toBe([0, 0, 0]);

    // Lea sees a card in her personal space, then accepts.
    $this->actingAs($this->lea)->get(route('workspace.dashboard', $this->leaPersonal))->assertSee('data-testid="allowance-request-card"', false);
    $this->actingAs($this->lea)->post(route('allowance-requests.accept', $link->public_id), ['personal' => $this->leaPersonal->public_id])->assertSessionHasNoErrors();

    expect(personalRows($this)[0])->toBe(1)->and(personalRows($this)[2])->toBe(1)
        ->and(engineFor($this->leaPersonal, '2027-03-10', '2027-12')->month('2027-06')->plannedIncome)->toBe('300.00');
});

it('finding 1: the member can decline or unlink, and only into their own personal space', function () {
    $this->actingAs($this->owner)->post(route('workspace.allowances.store', $this->household), ['member' => $this->lea->public_id, 'category' => $this->cat->public_id]);
    $link = AllowanceLink::sole();

    $this->actingAs($this->lea)->post(route('allowance-requests.decline', $link->public_id))->assertRedirect();
    expect($link->fresh()->status)->toBe(AllowanceLink::DECLINED);
    spend($this->household, $this->cat, '120', '2027-03-02', $this->lea);
    expect(personalRows($this))->toBe([0, 0, 0]);

    // A member may propose for themself; the target must be one of their own personal spaces.
    $this->actingAs($this->lea)->post(route('workspace.allowances.store', $this->household), ['member' => $this->lea->public_id, 'category' => $this->cat->public_id])->assertSessionHasNoErrors();
    expect($link->fresh()->status)->toBe(AllowanceLink::PENDING);
    $other = workspaceFor(User::factory()->create(), ['type' => 'personal']);
    $this->actingAs($this->lea)->post(route('allowance-requests.accept', $link->public_id), ['personal' => $other->public_id])->assertNotFound();
    $this->actingAs($this->lea)->post(route('allowance-requests.accept', $link->public_id), ['personal' => $this->household->public_id])->assertNotFound();

    $this->actingAs($this->lea)->post(route('allowance-requests.accept', $link->public_id), ['personal' => $this->leaPersonal->public_id])->assertSessionHasNoErrors();
    $this->actingAs($this->lea)->delete(route('allowance-requests.unlink', $link->public_id))->assertRedirect();
    expect(AllowanceLink::count())->toBe(0);
});

it('finding 2: converts amounts with the accepted exchange rate when currencies differ', function () {
    $this->household->update(['currency' => 'EUR']);
    $this->leaPersonal->update(['currency' => 'CAD']);
    $this->actingAs($this->owner)->post(route('workspace.allowances.store', $this->household), ['member' => $this->lea->public_id, 'category' => $this->cat->public_id]);
    $link = AllowanceLink::sole();

    $this->actingAs($this->lea)->get(route('allowance-requests'))->assertSee('1.000000')
        ->assertSee(__('allowance.rate_warning', ['from' => 'EUR']));
    $this->actingAs($this->lea)->post(route('allowance-requests.accept', $link->public_id), ['personal' => $this->leaPersonal->public_id, 'exchange_rate' => '0'])
        ->assertSessionHasErrors('exchange_rate');
    expect(personalRows($this))->toBe([0, 0, 0]);

    $this->actingAs($this->lea)->post(route('allowance-requests.accept', $link->public_id), ['personal' => $this->leaPersonal->public_id, 'exchange_rate' => '1,4567895'])->assertSessionHasNoErrors();
    expect((string) $link->fresh()->exchange_rate)->toBe('1.4567895000');

    $this->actingAs($this->owner)->put(route('workspace.allowances.plan', [$this->household, $link->public_id]), ['month' => '2027-03', 'amount' => '300', 'scope' => 'forward']);
    // 300 EUR × 1.4567895 = 437.03685 → 437.04 CAD (half-up; the typed rate is kept with 10 decimals)
    expect(engineFor($this->leaPersonal, '2027-03-10', '2027-12')->month('2027-04')->plannedIncome)->toBe('437.04');

    spend($this->household, $this->cat, '100.01', '2027-03-04', $this->lea);
    expect(Transaction::query()->withoutGlobalScopes()->where('workspace_id', $this->leaPersonal->id)->sole()->amount)->toBe('145.69');

    $this->actingAs($this->owner)->get(route('workspace.allowances', $this->household))
        ->assertSee('data-testid="allowance-amounts"', false)->assertSee('1 EUR = 1.4567895 CAD');

    // New rate: planned entries from this month on follow, recorded payments do not.
    $this->actingAs($this->lea)->put(route('allowance-requests.rate', $link->public_id), ['exchange_rate' => '1.5'])->assertSessionHasNoErrors();
    expect(engineFor($this->leaPersonal, '2027-03-10', '2027-12')->month('2027-04')->plannedIncome)->toBe('450.00')
        ->and(Transaction::query()->withoutGlobalScopes()->where('workspace_id', $this->leaPersonal->id)->sole()->amount)->toBe('145.69');
});

it('finding 2: converts both ways with half-up rounding', function () {
    expect(AllowanceService::toHousehold('437.04', '1.456790'))->toBe('300.00')
        ->and(AllowanceService::toPersonal('0.01', '1.456790'))->toBe('0.01')
        ->and(AllowanceService::toPersonal('2.50', '0.500000'))->toBe('1.25')
        ->and(AllowanceService::toPersonal('0.05', '0.500000'))->toBe('0.03');
});
