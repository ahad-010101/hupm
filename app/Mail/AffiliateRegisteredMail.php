<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the office: somebody signed up as an affiliate.  [WP-60]
 *
 * A pointer to the record, like ApplicationSubmittedMail. Contact details stay
 * in the admin console.
 */
class AffiliateRegisteredMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $name,
        public string $company,
        public string $receivedAt,
        public string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New affiliate sign-up waiting for approval');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.affiliate_registered');
    }
}
