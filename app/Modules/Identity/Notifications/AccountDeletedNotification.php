<?php

namespace App\Modules\Identity\Notifications;

use App\Modules\Shared\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountDeletedNotification extends Notification
{
    public function __construct(private string $url, private CarbonImmutable $until) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $date = ['date' => Format::date($this->until)];

        return (new MailMessage)
            ->subject(__('mail.deleted.subject', $date))
            ->greeting(__('mail.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.deleted.intro', $date))
            ->action(__('mail.deleted.action'), $this->url)
            ->line(__('mail.deleted.after'))
            ->line(__('mail.deleted.ignore'))
            ->salutation(__('mail.salutation'));
    }
}
