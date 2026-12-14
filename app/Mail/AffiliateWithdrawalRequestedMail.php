<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the office: an affiliate asked to be paid.  [WP-62]
 *
 * No property is called $company: the mail layout's composer owns that name.
 */
class AffiliateWithdrawalRequestedMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public string $name,
        public string $amount,
        public string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Affiliate withdrawal request: '.$this->amount);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.affiliate_withdrawal_requested');
    }
}
