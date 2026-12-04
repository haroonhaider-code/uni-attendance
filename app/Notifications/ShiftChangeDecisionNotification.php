<?php

namespace App\Notifications;

use App\Models\ShiftChangeRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Shift change decision notification (Haroon, 2026-12-04).
 *
 * In-app ONLY (database channel) — no email/SMTP is involved, so
 * this works with MAIL_MAILER=log today. The request owner sees it
 * in the nav bell and on the notifications page. Sent from
 * ShiftChangeRequestController approve()/reject() via notifyOwner().
 * Actions: head-approved (Head's first step — HR decides next),
 * approved (final — shift changed / scheduled), rejected.
 */
class ShiftChangeDecisionNotification extends Notification
{
    use Queueable;

    public function __construct(
        public ShiftChangeRequest $shiftChange,
        public string $action, // head-approved | approved | rejected
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $change = $this->shiftChange;
        $from = $change->fromShift?->name ?? '—';
        $to = $change->toShift?->name ?? '—';
        $effective = $change->effective_from instanceof \DateTimeInterface
            ? $change->effective_from->format('Y-m-d')
            : (string) $change->effective_from;

        $message = match ($this->action) {
            'head-approved' => "Your shift change request ({$from} to {$to}, from {$effective}) was approved by your department head — HR gives the final approval now.",
            'approved' => $change->applied_at
                ? "Your shift change request was approved — you are now on {$to} (from {$effective})."
                : "Your shift change request was approved — your shift changes to {$to} on {$effective}.",
            'rejected' => "Your shift change request ({$from} to {$to}, from {$effective}) was rejected.",
            default => "Your shift change request ({$from} to {$to}, from {$effective}) was {$this->action}.",
        };

        return [
            'shift_change_request_id' => $change->id,
            'employee_name' => $change->employee?->name,
            'from_shift' => $from,
            'to_shift' => $to,
            'effective_from' => $effective,
            'action' => $this->action,
            'decided_by' => $change->decidedBy?->name ?? $change->headDecidedBy?->name,
            'decision_note' => $change->decision_note ?? $change->head_decision_note,
            'message' => $message,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
