<?php

use App\Modules\Identity\Models\User;
use App\Modules\Insights\Notifications\MonthRecapNotification;
use App\Modules\Insights\Services\MonthRecapService;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Notification;

/*
| Month-end recap: when a month is closed, each member gets the month's
| statement by email with a detailed PDF; the PDF can also be downloaded.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-04-10 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Noah', 'locale' => 'fr']);
    $this->ws = workspaceFor($this->owner, ['name' => 'Foyer Martin', 'start_month' => '2027-01-01', 'opening_balance' => '1000.00']);
    $this->partner = addMember($this->ws, WorkspaceMember::MEMBER, User::factory()->create(['name' => 'Ines', 'locale' => 'en']));
    $this->groceries = makeCategory($this->ws, 'Épicerie');
    $this->outings = makeCategory($this->ws, 'Sorties');
    $salary = makeIncomeSource($this->ws);

    foreach (['2027-02', '2027-03'] as $ym) {
        $income = planLine($this->ws, $salary, $ym, '3000');
        earn($this->ws, '3000', $ym.'-01', $income);
        planLine($this->ws, $this->groceries, $ym, '600');
        planLine($this->ws, $this->outings, $ym, '100');
    }
    spend($this->ws, $this->groceries, '500.00', '2027-02-10');
    spend($this->ws, $this->groceries, '550.00', '2027-03-10');
    spend($this->ws, $this->outings, '180.00', '2027-03-12'); // over budget
});

function closeMonth($t, string $ym, ?User $by = null)
{
    return $t->actingAs($by ?? $t->owner)->post(route('workspace.planning.close', $t->ws), ['month' => $ym]);
}

it('sends the recap with its PDF to every member when a month is closed', function () {
    Notification::fake();

    closeMonth($this, '2027-03')->assertSessionHasNoErrors();

    Notification::assertSentTo([$this->owner, $this->partner], MonthRecapNotification::class, function (MonthRecapNotification $n, array $channels, User $user) {
        App::setLocale($user->preferredLocale());
        $mail = $n->toMail($user);
        $html = (string) $mail->render();

        expect($n->month)->toBe('2027-03')
            ->and($n->updated)->toBeFalse()
            ->and($mail->rawAttachments)->toHaveCount(1)
            ->and($mail->rawAttachments[0]['data'])->toStartWith('%PDF');

        if ($user->is($this->owner)) {
            expect($mail->subject)->toBe('Récapitulatif de mars 2027 · Foyer Martin')
                ->and($html)->toContain('Début du mois')
                ->and($html)->toContain('au-dessus du budget')
                ->and($html)->toContain('180 %')
                ->and($html)->toContain("5\u{00A0}770\u{00A0}$") // whole amounts in the email
                ->and($html)->not->toContain("5\u{00A0}770,00")
                ->and($mail->rawAttachments[0]['name'])->toBe('recapitulatif-2027-03.pdf');
        } else {
            expect($mail->subject)->toBe('Your March 2027 recap · Foyer Martin')
                ->and($html)->toContain('Start of month')
                ->and($html)->toContain('Spending by category')
                ->and((string) $mail->render()->toHtml())->not->toContain('&lt;table');
        }

        return true;
    });
});

it('builds a statement whose lines add up to the closing balance', function () {
    $recap = app(MonthRecapService::class)->build($this->ws->fresh(), '2027-03');
    $s = $recap['statement'];

    // February: 1 000 + 3 000 − 500 = 3 500; March: 3 500 + 3 000 − 730 = 5 770.
    expect($s['opening'])->toBe('3500.00')
        ->and($s['income'])->toBe('3000.00')
        ->and($s['expenses'])->toBe('730.00')
        ->and($s['other'])->toBe('0.00')
        ->and($s['other_parts'])->not->toHaveKey('misc')
        ->and($s['closing'])->toBe('5770.00')
        ->and($recap['previous']['expenses'])->toBe('500.00')
        ->and($recap['over']->pluck('label')->all())->toBe(['Sorties'])
        // Planned result 2 300, actual 2 270: 30 worse than planned.
        ->and($recap['variance'])->toBe('-30.00');
});

it('does not send to a member who turned the recap off, nor to an unverified address', function () {
    Notification::fake();
    $this->partner->forceFill(['monthly_recap' => false])->save();
    $unverified = addMember($this->ws, WorkspaceMember::MEMBER, User::factory()->unverified()->create());

    closeMonth($this, '2027-03');

    Notification::assertSentTo($this->owner, MonthRecapNotification::class);
    Notification::assertNotSentTo([$this->partner, $unverified], MonthRecapNotification::class);
});

it('says "updated" when a month is closed again after a reopen', function () {
    Notification::fake();
    closeMonth($this, '2027-03');
    $this->actingAs($this->owner)->delete(route('workspace.planning.reopen', $this->ws), ['month' => '2027-03']);
    closeMonth($this, '2027-03');

    $sent = Notification::sent($this->owner, MonthRecapNotification::class);
    expect($sent)->toHaveCount(2)
        ->and($sent[0]->updated)->toBeFalse()
        ->and($sent[1]->updated)->toBeTrue();
    App::setLocale('fr');
    expect($sent[1]->toMail($this->owner)->subject)->toBe('Récapitulatif mis à jour de mars 2027 · Foyer Martin');
});

it('sends nothing when an old month is closed to catch up, or when the admin turned it off', function () {
    Notification::fake();

    closeMonth($this, '2027-01');
    Notification::assertNothingSent();

    settings()->set('features.month_recap', false);
    closeMonth($this, '2027-03');
    Notification::assertNothingSent();
});

it('drops a queued recap when the month was reopened before it went out', function () {
    $n = new MonthRecapNotification($this->ws, '2027-03', 'Noah');
    expect($n->shouldSend($this->owner, 'mail'))->toBeFalse();

    closeMonth($this, '2027-03');
    expect($n->shouldSend($this->owner, 'mail'))->toBeTrue();
});

it('really sends the email through the mailer', function () {
    closeMonth($this, '2027-03');

    $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
    $to = collect($messages)->map(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress())->all();
    expect($to)->toContain($this->owner->email, $this->partner->email);
});

it('lets members download the month recap PDF, not outsiders', function () {
    closeMonth($this, '2027-03');

    $response = $this->actingAs($this->partner)->get(route('workspace.reports.month-recap', [$this->ws, '2027-03']));
    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF');

    $this->actingAs($this->owner)->get(route('workspace.reports.month-recap', [$this->ws, '2027-06']))->assertNotFound();
    $this->actingAs($this->owner)->get(route('workspace.reports.month-recap', [$this->ws, '2027-13']))->assertNotFound();
    $this->actingAs(User::factory()->create())->get(route('workspace.reports.month-recap', [$this->ws, '2027-03']))->assertNotFound(); // a space you are not in does not exist for you

    $this->actingAs($this->owner)->get(route('workspace.planning', [$this->ws, 'month' => '2027-03']))->assertSee(route('workspace.reports.month-recap', [$this->ws, '2027-03']), false);
});

it('saves the recap preference in Settings', function () {
    $this->actingAs($this->owner)->get(route('settings'))->assertSee('data-testid="monthly-recap"', false);

    $this->actingAs($this->owner)->put(route('settings.preferences'), ['locale' => 'fr', 'theme' => 'dark', 'planning_view' => 'monthly', 'monthly_recap' => '0', 'monthly_recap_pdf' => '0'])->assertSessionHasNoErrors();
    expect($this->owner->fresh()->monthly_recap_pdf)->toBeFalse();
    expect($this->owner->fresh()->monthly_recap)->toBeFalse();

    $this->actingAs($this->owner)->put(route('settings.preferences'), ['locale' => 'fr', 'theme' => 'dark', 'planning_view' => 'monthly', 'monthly_recap' => '1']);
    expect($this->owner->fresh()->monthly_recap)->toBeTrue();
});

it('sends the recap without the PDF to someone who chose so, with a link to it in the app', function () {
    Notification::fake();
    $this->owner->forceFill(['monthly_recap_pdf' => false])->save();
    closeMonth($this, '2027-03');

    Notification::assertSentTo($this->owner, MonthRecapNotification::class, function (MonthRecapNotification $n, array $channels, User $user) {
        App::setLocale('fr');
        $mail = $n->toMail($user->fresh());
        expect($mail->rawAttachments)->toBe([])
            ->and((string) $mail->render())->toContain(route('workspace.reports.month-recap', [$this->ws, '2027-03']))
            // No amount in the preview text (locked screens).
            ->and($mail->viewData['preheader'])->not->toContain('$');

        return true;
    });
});

it('compares the month with the plan line by line, leaves other movements unjudged, and still adds up', function () {
    // Planned savings of 300, none set aside.
    $goal = makeGoal($this->ws, 'Vacances');
    planLine($this->ws, $goal, '2027-03', '300');
    $recap = app(MonthRecapService::class)->build($this->ws->fresh(), '2027-03');

    expect($recap['plan']['expenses']['gap'])->toBe('-30.00') // 730 spent, 700 planned
        ->and($recap['plan']['savings']['gap'])->toBe('-300.00')
        ->and($recap['plan']['other']['gap'])->toBeNull()
        ->and(array_sum(array_map(fn ($k) => (float) $recap['statement'][$k], ['opening', 'income'])) - (float) $recap['statement']['expenses'] - (float) $recap['statement']['savings'] + (float) $recap['statement']['other'])
        ->toEqual((float) $recap['statement']['closing']);
});

it('draws round gauges instead of the chips when the admin picked that template', function () {
    App::setLocale('fr');
    $html = fn () => (string) (new MonthRecapNotification($this->ws, '2027-03', 'Noah', false, $this->owner->id))->toMail($this->owner)->render();

    // Default template: chips, no image.
    expect($html())->toContain('✓')->not->toContain('data:image/png');

    settings()->set('mail.recap_style', 'gauges');
    expect($html())->toContain('data:image/png;base64,')
        ->toContain('Budget utilisé')
        ->toContain("730\u{00A0}\$\u{00A0}CA sur 700\u{00A0}\$\u{00A0}CA"); // figures stay written under the ring

    // Sent for real: the rings travel as inline images (cid:), not data: URIs.
    closeMonth($this, '2027-03');
    $sent = collect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->first()->getOriginalMessage();
    $inline = collect($sent->getAttachments())->filter(fn ($a) => $a->getDisposition() === 'inline');
    expect($inline)->toHaveCount(2) // income and budget used (no savings planned)
        ->and($sent->getHtmlBody())->toContain('cid:')->not->toContain('data:image/png')
        ->and($sent->getTextBody())->toContain('Budget');
});

it('signs the PDF with the app name only, not the PDF library or anyone else', function () {
    closeMonth($this, '2027-03');
    $svc = app(MonthRecapService::class);
    $pdf = $svc->pdf($svc->build($this->ws, '2027-03'));

    preg_match_all('#/(Producer|Creator|Author|Title) \(([^)]*)\)#', $pdf, $m, PREG_SET_ORDER);
    // PDF text strings are UTF-16 with a byte-order mark.
    $info = collect($m)->mapWithKeys(fn ($x) => [$x[1] => str_starts_with($x[2], "\xFE\xFF") ? mb_convert_encoding(substr($x[2], 2), 'UTF-8', 'UTF-16BE') : $x[2]]);
    expect($info->only(['Producer', 'Creator', 'Author'])->unique()->values()->all())->toBe([brand_name()])
        ->and($info['Title'] ?? '')->not->toBe('')
        ->and(strtolower($pdf))->not->toContain('dompdf')->not->toContain('claude')->not->toContain('anthropic');
});

it('opens the PDF with a summary and a dashboard: gauges, biggest spending, what needs attention', function () {
    closeMonth($this, '2027-03');
    App::setLocale('fr');
    $svc = app(MonthRecapService::class);
    $d = $svc->dashboard($svc->build($this->ws, '2027-03'));

    // March: 730 spent for 700 planned, outings 180 for 100.
    expect(implode(' ', $d['summary']))->toContain('Les dépenses dépassent le budget de 30,00')
        ->and(collect($d['gauges'])->pluck('label')->all())->toBe(['Revenus', 'Budget utilisé'])
        ->and(collect($d['gauges'])->firstWhere('label', 'Budget utilisé')['pct'])->toBe(104)
        ->and($d['top'][0]['label'])->toBe('Épicerie')
        ->and(implode(' ', $d['alerts']))->toContain('« Sorties » dépasse son budget de 80,00');
});

it('fills the side column with key figures and charts the last months', function () {
    closeMonth($this, '2027-03');
    App::setLocale('fr');
    $svc = app(MonthRecapService::class);
    $d = $svc->dashboard($svc->build($this->ws, '2027-03'));

    expect(collect($d['facts'])->pluck('label')->all())->toContain('Taux d’épargne', 'Variation du solde')
        ->and(collect($d['trend'])->pluck('month')->last())->toBe(Format::month(CarbonImmutable::parse('2027-03-01'), true))
        ->and(collect($d['trend'])->last()['current'])->toBeTrue()
        ->and(max(array_merge(...array_map(fn ($t) => [$t['income'], $t['expenses']], $d['trend']))))->toBe(100);
});
