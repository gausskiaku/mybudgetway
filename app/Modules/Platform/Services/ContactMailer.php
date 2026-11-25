<?php

namespace App\Modules\Platform\Services;

use App\Modules\Platform\Models\ContactMessage;
use Illuminate\Support\Facades\Mail;

/**
 * Emails a stored contact message to the contact address (admin setting,
 * falls back to the support address) and records why it could not be sent:
 *
 *  - no_address      no contact or support address in Settings > Branding
 *  - not_configured  no real mailer (the "log" / "array" mailers keep mail local)
 *  - failed          the mail server refused it or could not be reached
 *
 * Nothing about the message content is logged.
 */
class ContactMailer
{
    public const NO_ADDRESS = 'no_address';

    public const NOT_CONFIGURED = 'not_configured';

    public const FAILED = 'failed';

    public function send(ContactMessage $message): bool
    {
        $to = (string) (settings('brand.contact_email') ?: settings('brand.support_email'));
        if ($to === '') {
            return $this->fail($message, self::NO_ADDRESS);
        }
        if (! self::configured()) {
            return $this->fail($message, self::NOT_CONFIGURED);
        }

        try {
            $body = __('contact.mail_body', ['name' => $message->name, 'email' => $message->email, 'message' => $message->message], $message->locale);
            Mail::raw($body, function ($m) use ($to, $message) {
                $m->to($to)->replyTo($message->email, $message->name)
                    ->subject(__('contact.mail_subject', ['app' => brand_name(), 'subject' => $message->subject], $message->locale));
            });
        } catch (\Throwable) {
            return $this->fail($message, self::FAILED);
        }
        $message->forceFill(['mailed' => true, 'mail_error' => null])->save();

        return true;
    }

    /**
     * A mailer that really sends: SMTP (or any transport other than log).
     * Tests use the in-memory "array" mailer, which counts as configured.
     */
    public static function configured(): bool
    {
        $mailer = (string) config('mail.default');

        return $mailer !== 'log' && ($mailer !== 'array' || app()->environment('testing'));
    }

    private function fail(ContactMessage $message, string $reason): bool
    {
        $message->forceFill(['mailed' => false, 'mail_error' => $reason])->save();

        return false;
    }
}
