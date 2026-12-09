<?php

namespace App\Modules\Identity\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = $this->resetUrl($notifiable);

        $minutes = ['minutes' => config('auth.passwords.users.expire', 60)];

        return (new MailMessage)
            ->subject(__('mail.reset.subject'))
            ->markdown('mail.notification', [
                'eyebrow' => __('mail.reset.eyebrow'),
                'title' => __('mail.reset.title'),
                'preheader' => __('mail.reset.preheader', $minutes),
                'note' => __('mail.reset.expires', $minutes),
            ])
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.reset.intro'))
            ->action(__('mail.reset.action'), $url)
            ->line(__('mail.reset.ignore'))
            ->salutation(__('mail.salutation'));
    }
}
