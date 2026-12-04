<?php

namespace App\Notifications;

use App\Models\PunchCorrectionRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Punch-correction decision notification (Round 3, Role I-4).
 *
 * In-app ONLY (database channel) — no email/SMTP is involved, so this
 * works with MAIL_MAILER=log today. The request owner sees it in the
 * nav bell and on the notifications page. Sent from
 * PunchCorrectionRequestController approve()/reject() via
 * notifyCorrectionOwner(). Mirrors LeaveDecisionNotification.
 */
class PunchCorrectionDecisionNotification extends Notification
{
    use Queueable;

    public function __construct(
        public PunchCorrectionRequest $correction,
        public string $action, // approved | rejected | head_approved
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $correction = $this->correction;
        $date = $correction->date instanceof \DateTimeInterface ? $correction->date->format('Y-m-d') : (string) $correction->date;

        // Regularisation Flow (2026-12-04): a head approval is a
        // different event from a final decision — the decider is
        // the head (headDecidedBy), not decidedBy, and the message
        // says the request went to HR instead of "was approved".
        $isHeadStep = $this->action === 'head_approved';
        $decider = $isHeadStep ? $correction->headDecidedBy : $correction->decidedBy;

        return [
            'correction_id' => $correction->id,
            'employee_name' => $correction->employee?->name,
            'date' => $date,
            'claimed_in' => $correction->claimed_in,
            'claimed_out' => $correction->claimed_out,
            'action' => $this->action,
            'decided_by' => $decider?->name,
            'decision_note' => $isHeadStep ? $correction->head_decision_note : $correction->decision_note,
            'message' => $isHeadStep
                ? "Your punch correction request for {$date} was approved by your department head" . ($decider ? " ({$decider->name})" : '') . " and forwarded to HR for final approval."
                : "Your punch correction request for {$date} was {$this->action}" . ($correction->decidedBy ? " by {$correction->decidedBy->name}" : '') . '.',
        ];
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
