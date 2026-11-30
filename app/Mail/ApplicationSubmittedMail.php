<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * "A new rental application has arrived", to the office.  [WP-58]
 *
 * Its own Mailable, like ContactMessage, because it travels to the office
 * rather than to a resident.
 *
 * **It carries a pointer, not the application.** Reference, name, the property
 * asked about, and a link into the admin console. Mailboxes are forwarded,
 * synced to phones and kept for years; the answers and documents stay behind
 * the login where they are encrypted and every view of them is audited.
 */
class ApplicationSubmittedMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $reference,
        public string $applicantName,
        public string $property,
        public string $submittedAt,
        public string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New rental application: '.$this->reference);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.application_submitted');
    }
}
