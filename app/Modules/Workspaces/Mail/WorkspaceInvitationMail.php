<?php

namespace App\Modules\Workspaces\Mail;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Invitation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Bilingual invitation (French and English in the same message), because
 * the invitee may not have an account and thus no language preference yet.
 */
class WorkspaceInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Invitation $invitation,
        public string $token,
        public User $inviter,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('mail.invitation.subject', ['name' => $this->inviter->name], 'fr')
                .' / '.__('mail.invitation.subject', ['name' => $this->inviter->name], 'en'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.invitation',
            with: [
                'url' => route('invitations.show', ['token' => $this->token]),
                'inviterName' => $this->inviter->name,
                'workspaceName' => $this->invitation->workspace->name,
                'days' => Invitation::TTL_DAYS,
            ],
        );
    }
}
