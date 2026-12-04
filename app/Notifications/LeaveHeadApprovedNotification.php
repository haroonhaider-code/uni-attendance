<?php

namespace App\Notifications;

use App\Models\Leave;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Head-approved notification (two-step approval, P0-3, 2026-12-04).
 *
 * In-app ONLY (database channel) — no email/SMTP is involved, so this
 * works with MAIL_MAILER=log today. Sent to HR/admin when a Department
 * Head approves a leave (step 1): the leave is head_approved and now
 * awaits THEIR final approval (leaves.final-approve). The leave owner
 * gets a different notification (LeaveDecisionNotification with action
 * 'head_approved' — "sent to HR for final approval", never "approved").
 */
class LeaveHeadApprovedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Leave $leave,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $leave = $this->leave;

        return [
            'leave_id' => $leave->id,
            'employee_name' => $leave->employee?->name,
            'department' => $leave->employee?->department?->name,
            'type' => $leave->type,
            'from_date' => $leave->from_date instanceof \DateTimeInterface ? $leave->from_date->format('Y-m-d') : (string) $leave->from_date,
            'to_date' => $leave->to_date instanceof \DateTimeInterface ? $leave->to_date->format('Y-m-d') : (string) $leave->to_date,
            'half_day' => (bool) $leave->half_day,
            'half_period' => $leave->half_period,
            'action' => 'head_approved',
            'decided_by' => $leave->decidedBy?->name,
            'decision_note' => $leave->decision_note,
            'message' => ($leave->employee?->name ?? '—')."'s ".$leave->type.' leave ('.$leave->from_date.' to '.$leave->to_date.') was approved by Department Head '.($leave->decidedBy?->name ?? '—').' and awaits your final approval.',
        ];
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
