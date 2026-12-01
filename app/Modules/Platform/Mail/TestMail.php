<?php

namespace App\Modules\Platform\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Sent from Settings > Email: shows the admin what people receive.
 */
class TestMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: __('admin_settings.test_mail_subject', ['app' => brand_name()]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.test');
    }
}
