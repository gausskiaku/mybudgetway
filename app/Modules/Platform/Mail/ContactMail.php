<?php

namespace App\Modules\Platform\Mail;

use App\Modules\Platform\Models\ContactMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Symfony\Component\Mime\Email;

/**
 * A message of the contact form, sent to the support address. Replying
 * answers the person who wrote.
 */
class ContactMail extends Mailable
{
    public function __construct(public ContactMessage $contact) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('contact.mail_subject', ['app' => brand_name(), 'subject' => $this->contact->subject], $this->contact->locale),
            using: [fn (Email $email) => $email->replyTo(new \Symfony\Component\Mime\Address($this->contact->email, (string) $this->contact->name))],
            replyTo: [new Address($this->contact->email, $this->contact->name)],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.contact', with: [
            'subjectLine' => (string) $this->contact->subject,
            'name' => (string) $this->contact->name,
            'email' => (string) $this->contact->email,
            'body' => (string) $this->contact->message,
            'locale' => $this->contact->locale,
        ]);
    }
}
