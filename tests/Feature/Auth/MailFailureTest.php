<?php

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Invitation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/*
| A mail server that refuses the connection (wrong host, port, password or
| certificate) must never turn sign-up or "send a new link" into a 500.
*/

function useRefusingMailer(): void
{
    Mail::extend('refusing', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('Connection could not be established with host "ssl://mail.example.test:465"');
        }

        public function __toString(): string
        {
            return 'refusing://';
        }
    });

    config(['mail.mailers.refusing' => ['transport' => 'refusing'], 'mail.default' => 'refusing']);
}

it('creates the account and logs in without a 500 when the verification email cannot be sent', function () {
    useRefusingMailer();
    Log::spy();

    $this->post('/register', registrationPayload())
        ->assertRedirect('/app')
        ->assertSessionHas(User::VERIFICATION_MAIL_FAILED, true);

    $user = User::where('email', 'new.person@example.test')->first();
    expect($user)->not->toBeNull();
    $this->assertAuthenticatedAs($user);

    Log::shouldHaveReceived('error')->withArgs(fn ($message, $context = []) => str_contains($message, 'verification')
        && str_contains($context['error'] ?? '', 'Connection could not be established'))->once();

    // The "check your inbox" screen says the email did not leave, once.
    $this->get('/email/verify')->assertOk()->assertSee('role="alert"', false);
    $this->get('/email/verify')->assertOk()->assertDontSee('role="alert"', false);
});

it('answers "send a new link" without a 500 when the mail server refuses', function () {
    useRefusingMailer();
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->post('/email/verification-notification')
        ->assertRedirect()
        ->assertSessionHas(User::VERIFICATION_MAIL_FAILED, true);

    $this->actingAs($user)->get('/email/verify')
        ->assertOk()
        ->assertSee('role="alert"', false)
        ->assertDontSee(__('auth.verify_sent'));
});

it('keeps the neutral password reset message when the mail server refuses', function () {
    useRefusingMailer();
    User::factory()->create(['email' => 'me@example.test']);

    $this->post('/forgot-password', ['email' => 'me@example.test'])
        ->assertRedirect()
        ->assertSessionHas('status');
});

it('keeps the invitation and shows a link to share when the mail server refuses', function () {
    useRefusingMailer();
    $owner = User::factory()->create();
    $workspace = workspaceFor($owner, ['name' => 'Household']);

    $this->actingAs($owner)
        ->post(route('workspace.invitations.store', $workspace), ['email' => 'partner@example.test', 'role' => 'member'])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', fn ($toast) => str_contains($toast, '/invitations/'));

    expect(Invitation::where('email', 'partner@example.test')->exists())->toBeTrue();
});
