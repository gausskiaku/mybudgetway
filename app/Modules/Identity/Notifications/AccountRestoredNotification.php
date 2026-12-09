<?php

namespace App\Modules\Identity\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountRestoredNotification extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('mail.restored.subject'))
            ->markdown('mail.notification', [
                'eyebrow' => __('mail.restored.eyebrow'),
                'title' => __('mail.restored.title'),
                'preheader' => __('mail.restored.preheader'),
            ])
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.restored.intro'))
            ->action(__('mail.restored.action'), route('login'))
            ->line(__('mail.restored.ignore'))
            ->salutation(__('mail.salutation'));
    }
}
