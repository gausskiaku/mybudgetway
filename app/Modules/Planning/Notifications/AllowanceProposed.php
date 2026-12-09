<?php

namespace App\Modules\Planning\Notifications;

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\AllowanceLink;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a member that someone proposes to mirror their household allowance
 * in their personal budget. Nothing happens until they accept.
 */
class AllowanceProposed extends Notification
{
    public function __construct(public AllowanceLink $link, public Workspace $household, public User $by) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $params = ['name' => $this->by->name, 'household' => $this->household->name];

        return (new MailMessage)
            ->subject(__('allowance.mail.subject', $params))
            ->markdown('mail.notification', [
                'eyebrow' => __('mail.allowance.eyebrow').' · '.$this->household->name,
                'title' => __('allowance.mail.subject', $params),
                'preheader' => __('mail.allowance.preheader'),
                'note' => __('allowance.mail.consent'),
            ])
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('allowance.mail.intro', $params))
            ->action(__('allowance.mail.action'), route('allowance-requests'))
            ->salutation(__('mail.salutation'));
    }
}
