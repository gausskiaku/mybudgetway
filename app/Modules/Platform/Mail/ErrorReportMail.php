<?php

namespace App\Modules\Platform\Mail;

use App\Modules\Platform\Models\ErrorReport;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ErrorReportMail extends Mailable
{
    public function __construct(public ErrorReport $report) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('mail.error.subject', [
            'app' => brand_name(),
            'status' => $this->report->status ?: __('admin.errors_page.browser'),
            'path' => $this->report->path,
        ]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.error-report', with: ['r' => $this->report]);
    }
}
