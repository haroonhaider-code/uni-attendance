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
 * toggle and the honest SMTP-OFF rule — this class never decides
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
        $settings = EmailSettings::all();

        return new Envelope(
            from: new \Illuminate\Mail\Mailables\Address(
                $settings['mail_from_address'] ?? EmailSettings::SENDER_EMAIL,
                $settings['mail_from_name'] ?? config('app.name')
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
