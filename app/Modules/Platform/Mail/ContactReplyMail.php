<?php

namespace App\Modules\Platform\Mail;

use App\Modules\Platform\Models\ContactMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The answer written in Administration > Messages, with the question under it. */
class ContactReplyMail extends Mailable
{
    public function __construct(public ContactMessage $contact, public string $answer)
    {
        // The whole message (title, signature, footer) in the person's language.
        $this->locale($contact->locale ?: config('app.locale'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Re: '.$this->contact->subject);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.contact-reply', with: [
            'name' => (string) $this->contact->name,
            'body' => $this->answer,
            'question' => (string) $this->contact->message,
            'subjectLine' => (string) $this->contact->subject,
            'lang' => $this->contact->locale,
        ]);
    }
}
