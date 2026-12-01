<?php

use App\Modules\Engine\CategoryStatus;
use App\Modules\Engine\Support\M;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\Mail\ContactReplyMail;
use App\Modules\Platform\Mail\ErrorReportMail;
use App\Modules\Platform\Models\ContactMessage;
use App\Modules\Platform\Models\ErrorReport;
use App\Modules\Platform\Services\ErrorReporter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->admin = User::factory()->platformAdmin()->create(['locale' => 'en', 'email' => 'boss@example.test']);
    $this->user = User::factory()->create(['locale' => 'en']);
});

// ---- 100 % = complete ------------------------------------------------------------
it('is complete at exactly 100 % and exceeded above', function (string $actual, int $exceed, string $status) {
    expect(CategoryStatus::evaluate(M::of('1650.00', 'CAD'), M::of($actual, 'CAD'), 80, $exceed))->toBe($status);
})->with([
    'below 80' => ['1319.99', 100, 'normal'], 'at 80' => ['1320.00', 100, 'warning'], 'one cent before' => ['1649.99', 100, 'warning'],
    'exactly' => ['1650.00', 100, 'full'], 'one cent above' => ['1650.01', 100, 'exceeded'],
    'custom 110, at 105' => ['1732.50', 110, 'warning'], 'custom 110, above' => ['1815.01', 110, 'exceeded'], 'custom 90' => ['1485.00', 90, 'exceeded'],
]);

it('shows Complete without an alert, and Exceeded in bright red', function () {
    $ws = workspaceFor($this->user, ['start_month' => now()->startOfMonth()->toDateString()]);
    $rent = makeCategory($ws, 'My rent');
    planLine($ws, $rent, now()->format('Y-m'), '1650.00');
    $tx = spend($ws, $rent, '1650.00', now()->toDateString());
    $html = $this->actingAs($this->user)->get(route('workspace.planning', $ws))->assertOk()->getContent();
    expect($html)->toContain('Complete')->not->toContain('bg-exceeded text-on-exceeded');
    $tx->update(['amount' => '1650.01']);
    expect($this->get(route('workspace.planning', $ws))->getContent())->toContain('bg-exceeded text-on-exceeded')->toContain('Exceeded');
});

// ---- Replying to messages ----------------------------------------------------------
it('answers a contact message from the admin, by email, and keeps the answer', function () {
    Mail::fake();
    $m = ContactMessage::query()->forceCreate(['name' => 'Ana', 'email' => 'ana@example.test', 'subject' => 'Help', 'message' => 'How?', 'locale' => 'fr']);
    $this->actingAs($this->admin)->get(route('admin.messages'))->assertOk()->assertSee('data-testid="reply-form"', false);
    $this->post(route('admin.messages.reply', $m->public_id), ['reply' => ''])->assertSessionHasErrors('reply');
    $this->post(route('admin.messages.reply', $m->public_id), ['reply' => "Like <b>this</b>\nDone"])->assertSessionHasNoErrors();
    Mail::assertSent(ContactReplyMail::class, fn ($mail) => $mail->hasTo('ana@example.test'));
    $m->refresh();
    expect($m->reply)->toContain('Done')->and($m->handled_at)->not->toBeNull()->and($m->replied_by)->toBe($this->admin->id)
        ->and((new ContactReplyMail($m, $m->reply))->render())->toContain('Bonjour Ana')->toContain('How?')->not->toContain('<b>this</b>');
    expect(DB::table('contact_messages')->value('reply'))->not->toContain('Done'); // encrypted
    $this->get(route('admin.messages', ['show' => 'handled']))->assertSee('data-testid="message-reply"', false);
    $this->actingAs($this->user)->post(route('admin.messages.reply', $m->public_id), ['reply' => 'x'])->assertNotFound();
});

it('does not mark as answered a message whose email was refused', function () {
    config(['mail.default' => 'log']);
    $m = ContactMessage::query()->forceCreate(['name' => 'Ana', 'email' => 'ana@example.test', 'subject' => 'Help', 'message' => 'How?', 'locale' => 'fr']);
    $this->actingAs($this->admin)->post(route('admin.messages.reply', $m->public_id), ['reply' => 'Hi'])->assertSessionHasErrors('reply');
    expect($m->fresh()->replied_at)->toBeNull();
});

// ---- Errors --------------------------------------------------------------------------
function boom(string $message = 'Something broke'): void
{
    Route::middleware('web')->get('/boom/{id}', function () use ($message) {
        throw new RuntimeException($message);
    });
}

it('emails the admin the first time a page fails, with the message and the place', function () {
    Mail::fake();
    boom();
    $this->get('/boom/01M8RY35WZA3T29MK51NK954FA?secret=1')->assertStatus(500);
    $r = ErrorReport::query()->sole();
    expect($r->status)->toBe(500)->and($r->message)->toBe('Something broke')->and($r->path)->toBe('GET /boom/{id}')->and($r->place)->toContain('Round10Test.php');
    Mail::assertSent(ErrorReportMail::class, fn ($mail) => $mail->hasTo('boss@example.test') && str_contains($mail->render(), 'Something broke'));

    $this->get('/boom/7')->assertStatus(500);
    Mail::assertSentCount(1); // grouped, no second email the same day
    expect(ErrorReport::query()->sole()->hits)->toBe(2);

    $this->travel(25)->hours();
    $this->get('/boom/7');
    Mail::assertSentCount(2);
});

it('never reports amounts, addresses, identifiers nor database values', function () {
    $e = new QueryException('mysql', 'insert into `t` (`a`) values (?)', ['secret@example.test'], new PDOException("SQLSTATE[23000]: Duplicate entry 'secret@example.test-1234.56' for key 'x'"));
    expect(ErrorReporter::clean($e))->not->toContain('secret')->not->toContain('1234.56')->toContain('insert into');
    expect(ErrorReporter::clean(new RuntimeException('Balance 4321.09 of me@example.test in 01M8RY35WZA3T29MK51NK954FA')))->toBe('Balance {amount} of {email} in {id}');
    expect(ErrorReporter::path('w/01M8RY35WZA3T29MK51NK954FA/goals/12/'.str_repeat('a', 64)))->toBe('w/{id}/goals/{id}/{id}');
});

it('reports a broken link of the app, not the robots', function () {
    Mail::fake();
    $this->get('/wp-login.php')->assertNotFound();
    $this->get('/nothing', ['referer' => 'https://evil.example/'])->assertNotFound();
    expect(ErrorReport::query()->count())->toBe(0);
    $this->get('/nothing', ['referer' => config('app.url').'/guide'])->assertNotFound();
    expect(ErrorReport::query()->sole()->status)->toBe(404);
    Mail::assertSentCount(1);
});

it('lists the errors, marks them fixed, and reopens the ones that come back', function () {
    Mail::fake();
    boom();
    $this->get('/boom/1');
    $r = ErrorReport::query()->sole();
    $this->actingAs($this->admin)->get(route('admin.errors'))->assertOk()->assertSee('Something broke');
    $this->post(route('admin.errors.resolve', $r->public_id));
    $this->get(route('admin.errors'))->assertDontSee('Something broke');
    $this->get('/boom/1');
    expect($r->fresh()->resolved_at)->toBeNull();
    Mail::assertSentCount(2);
    $this->actingAs($this->user)->get(route('admin.errors'))->assertNotFound();
});

it('can be switched off or sent elsewhere, and never breaks the error page', function () {
    Mail::fake();
    settings()->set('alerts.email', 'ops@example.test');
    boom();
    $this->get('/boom/1');
    Mail::assertSent(ErrorReportMail::class, fn ($mail) => $mail->hasTo('ops@example.test'));
    settings()->set('alerts.enabled', false);
    $this->get('/boom/1');
    expect(ErrorReport::query()->sole()->hits)->toBe(1);

    settings()->set('alerts.enabled', true);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));
    $this->travel(25)->hours();
    $this->get('/boom/1')->assertStatus(500);
    expect(ErrorReport::query()->sole()->notified_at)->toBeNull(); // tried again next time
    Schema::drop('error_reports');
    $this->get('/boom/1')->assertStatus(500);
    $this->artisan('migrate:fresh');
});

// ---- Light bulb --------------------------------------------------------------------------
it('explains the circles with a light bulb, in both languages', function () {
    $ws = workspaceFor($this->user);
    foreach (['en', 'fr'] as $l) {
        $this->user->update(['locale' => $l]);
        $this->actingAs($this->user)->get(route('workspace.circles', $ws))->assertOk()->assertSee('data-testid="circle-bulb"', false)
            ->assertSee(__('circles.bulb.before_title', [], $l))->assertDontSee('circles.bulb');
    }
});
