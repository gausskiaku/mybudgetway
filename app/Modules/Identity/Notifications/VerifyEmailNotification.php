<?php

namespace App\Modules\Identity\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

class VerifyEmailNotification extends VerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        $url = $this->verificationUrl($notifiable);

        return (new MailMessage)
            ->subject(__('mail.verify.subject'))
            ->markdown('mail.notification', [
                'eyebrow' => __('mail.verify.eyebrow'),
                'title' => __('mail.verify.title'),
                'preheader' => __('mail.verify.preheader'),
                'note' => __('mail.verify.expires', ['minutes' => config('auth.verification.expire', 60)]),
            ])
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.verify.intro'))
            ->action(__('mail.verify.action'), $url)
            ->line(__('mail.verify.ignore'))
            ->salutation(__('mail.salutation'));
    }
}
