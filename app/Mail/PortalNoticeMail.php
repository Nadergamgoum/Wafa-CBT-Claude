<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Client-portal notice (service-request events, invitations, account security). Carries only a subject, one neutral
 * line, the request reference and a sign-in link: never personal, medical or document content.
 */
class PortalNoticeMail extends Mailable
{
    use Queueable;

    public function __construct(public string $subjectLine, public string $line, public ?string $url, public string $lang = 'en',
        public bool $staff = false, public ?string $reference = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.portal-notice');
    }
}
