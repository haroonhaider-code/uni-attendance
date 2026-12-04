<?php

namespace App\Notifications;

use App\Models\Leave;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Leave filed notification (two-step approval, P1-3, 2026-12-04).
 *
 * In-app ONLY (database channel) — no email/SMTP is involved, so this
 * works with MAIL_MAILER=log today. Sent from LeaveController::store()
 * when a leave is filed: the Department Head of the applicant's
 * department is told a team member filed a leave (step 1 is theirs),
 * and HR/admin are told too (they may approve a pending leave
 * directly). The leave OWNER gets no notification here — filing is
 * their own action.
 */
class LeaveFiledNotification extends Notification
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
            'action' => 'filed',
            'message' => 'New '.$leave->type.' leave from '.($leave->employee?->name ?? '—').' ('.$leave->from_date.' to '.$leave->to_date.') needs a decision.',
        ];
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
