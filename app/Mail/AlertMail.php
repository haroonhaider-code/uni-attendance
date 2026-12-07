<?php

namespace App\Mail;

use App\Services\EmailSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Generic alert email (2026-12-04): one mailable for every alert
 * type, sent only through AlertMailer (which enforces the per-type
 * toggle and the honest SMTP-OFF rule - this class never decides
 * whether an email may go out).
 *
 * Sender is Haroon's locked address attendance.cfd@nu.edu.pk
 * (EmailSettings), never a per-alert address.
 */
class AlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $subjectLine,
        public array $lines,
        public ?string $actionUrl = null,
        public ?string $actionLabel = null,
    ) {
    }

    public function envelope(): Envelope
    {
        // Master Report 8 P1-35: the sender comes from the LIVE
        // mail config (server .env MAIL_FROM_*), never from the
        // stored planned-settings JSON - a stale planned sender
        // must never be stamped on a real email.
        return new Envelope(
            from: new \Illuminate\Mail\Mailables\Address(
                config('mail.from.address', EmailSettings::SENDER_EMAIL),
                config('mail.from.name', config('app.name'))
            ),
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.alert',
            text: 'emails.alert',
            with: [
                'subjectLine' => $this->subjectLine,
                'lines' => $this->lines,
                'actionUrl' => $this->actionUrl,
                'actionLabel' => $this->actionLabel,
            ],
        );
    }
}
