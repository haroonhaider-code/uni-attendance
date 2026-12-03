<?php

namespace App\Notifications;

use App\Models\Leave;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Leave decision notification (Panel P1 fix, 2026-12-03).
 *
 * In-app ONLY (database channel) — no email/SMTP is involved, so this
 * works with MAIL_MAILER=log today. The leave owner sees it in the nav
 * bell and on the notifications page. Sent from LeaveController
 * approve()/reject()/cancel() via notifyLeaveOwner().
 */
class LeaveDecisionNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Leave $leave,
        public string $action, // approved | rejected | cancelled
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $leave = $this->leave;
        $past = ['approved' => 'approved', 'rejected' => 'rejected', 'cancelled' => 'cancelled'][$this->action] ?? $this->action;

        return [
            'leave_id' => $leave->id,
            'employee_name' => $leave->employee?->name,
            'type' => $leave->type,
            'from_date' => $leave->from_date instanceof \DateTimeInterface ? $leave->from_date->format('Y-m-d') : (string) $leave->from_date,
            'to_date' => $leave->to_date instanceof \DateTimeInterface ? $leave->to_date->format('Y-m-d') : (string) $leave->to_date,
            'half_day' => (bool) $leave->half_day,
            'half_period' => $leave->half_period,
            'action' => $this->action,
            'decided_by' => $leave->decidedBy?->name,
            'decision_note' => $leave->decision_note,
            'message' => "Your {$leave->type} leave ({$leave->from_date} to {$leave->to_date}) was {$past}" . ($leave->decidedBy ? " by {$leave->decidedBy->name}" : '') . '.',
        ];
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
