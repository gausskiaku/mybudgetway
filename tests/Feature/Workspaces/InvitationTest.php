<?php

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Workspaces\Mail\WorkspaceInvitationMail;
use App\Modules\Workspaces\Models\Invitation;
use App\Modules\Workspaces\Models\WorkspaceMember;
use App\Modules\Workspaces\Services\WorkspaceService;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->workspace = workspaceFor($this->owner, ['name' => 'Household']);
});

function sendInvitation($test, string $email = 'partner@example.test', string $role = 'member'): string
{
    $token = null;
    Mail::fake();
    $test->actingAs($test->owner)
        ->post(route('workspace.invitations.store', $test->workspace), ['email' => $email, 'role' => $role])
        ->assertSessionHasNoErrors();

    Mail::assertSent(WorkspaceInvitationMail::class, function ($mail) use (&$token, $email) {
        $token = $mail->token;

        return $mail->hasTo($email);
    });

    return $token;
}

it('sends a bilingual invitation and stores only a hash of the token', function () {
    $token = sendInvitation($this);

    $invitation = Invitation::sole();
    expect($invitation->token_hash)->toBe(hash('sha256', $token))
        ->and($invitation->token_hash)->not->toBe($token)
        ->and($invitation->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()))->toBeTrue();

    $mail = new WorkspaceInvitationMail($invitation, $token, $this->owner);
    $html = $mail->render();
    expect($html)->toContain(__('mail.invitation.action', [], 'fr'))
        ->toContain(__('mail.invitation.action', [], 'en'))
        ->toContain($token);
});

it('lets the invited person accept after logging in', function () {
    $token = sendInvitation($this);
    $partner = User::factory()->create(['email' => 'partner@example.test']);

    // Guest visits the link: token kept in session, asked to log in.
    auth()->logout();
    $this->get(route('invitations.show', $token))->assertOk()->assertSessionHas('invitation_token', $token);

    $this->actingAs($partner)->post(route('invitations.accept', $token))
        ->assertRedirect(route('workspace.dashboard', $this->workspace));

    expect($partner->roleIn($this->workspace))->toBe(WorkspaceMember::MEMBER)
        ->and(Invitation::sole()->accepted_at)->not->toBeNull()
        ->and(SecurityEvent::where('type', SecurityEvent::INVITATION_ACCEPTED)->count())->toBe(1);
});

it('sends a guest who registers back to the invitation', function () {
    $token = sendInvitation($this);
    $partner = User::factory()->create(['email' => 'partner@example.test']);

    $this->actingAs($partner)->withSession(['invitation_token' => $token])
        ->get('/app')->assertRedirect(route('invitations.show', $token));
});

it('rejects an invitation accepted with another email address', function () {
    $token = sendInvitation($this);
    $intruder = User::factory()->create(['email' => 'someone.else@example.test']);

    $this->actingAs($intruder)->post(route('invitations.accept', $token))
        ->assertSessionHasErrors('invitation');

    expect($intruder->isMemberOf($this->workspace))->toBeFalse();
});

it('rejects an expired invitation', function () {
    $token = sendInvitation($this);
    Invitation::query()->update(['expires_at' => now()->subMinute()]);
    $partner = User::factory()->create(['email' => 'partner@example.test']);

    $this->actingAs($partner)->post(route('invitations.accept', $token))->assertSessionHasErrors('invitation');
    $this->actingAs($partner)->get(route('invitations.show', $token))->assertSee(__('workspaces.invitations.state_expired'));
    expect($partner->isMemberOf($this->workspace))->toBeFalse();
});

it('rejects reuse of an accepted token', function () {
    $token = sendInvitation($this);
    $partner = User::factory()->create(['email' => 'partner@example.test']);
    $this->actingAs($partner)->post(route('invitations.accept', $token));

    // The member leaves, then tries the same link again.
    app(WorkspaceService::class)->leave($this->workspace, $partner);

    $this->actingAs($partner)->post(route('invitations.accept', $token))->assertSessionHasErrors('invitation');
    expect($partner->fresh()->isMemberOf($this->workspace))->toBeFalse();
});

it('rejects an unknown token', function () {
    $partner = User::factory()->create();
    $fake = str_repeat('a', 64);

    $this->actingAs($partner)->post(route('invitations.accept', $fake))->assertSessionHasErrors('invitation');
    $this->get(route('invitations.show', $fake))->assertSee(__('workspaces.invitations.state_invalid'));
});

it('requires a verified email to accept', function () {
    $token = sendInvitation($this);
    $partner = User::factory()->unverified()->create(['email' => 'partner@example.test']);

    $this->actingAs($partner)->post(route('invitations.accept', $token))->assertRedirect(route('verification.notice'));
    expect($partner->isMemberOf($this->workspace))->toBeFalse();
});

it('cannot invite someone as owner', function () {
    Mail::fake();
    $this->actingAs($this->owner)
        ->post(route('workspace.invitations.store', $this->workspace), ['email' => 'x@example.test', 'role' => 'owner'])
        ->assertSessionHasErrors('role');
    Mail::assertNothingSent();
});

it('does not invite an existing member twice', function () {
    Mail::fake();
    $member = addMember($this->workspace);

    $this->actingAs($this->owner)
        ->post(route('workspace.invitations.store', $this->workspace), ['email' => $member->email, 'role' => 'member'])
        ->assertSessionHasErrors('email');
});

it('rate limits invitations', function () {
    Mail::fake();
    for ($i = 0; $i < 20; $i++) {
        $this->actingAs($this->owner)->post(route('workspace.invitations.store', $this->workspace), ['email' => "i{$i}@example.test", 'role' => 'member']);
    }
    $this->actingAs($this->owner)
        ->post(route('workspace.invitations.store', $this->workspace), ['email' => 'last@example.test', 'role' => 'member'])
        ->assertStatus(429);
});

it('lets the owner revoke a pending invitation', function () {
    sendInvitation($this);
    $invitation = Invitation::sole();

    $this->actingAs($this->owner)->delete(route('workspace.invitations.destroy', [$this->workspace, $invitation]))->assertRedirect();
    expect(Invitation::count())->toBe(0);
});
