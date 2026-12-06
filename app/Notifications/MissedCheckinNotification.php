<?php

namespace App\Notifications;

use App\Models\Employee;
use App\Models\Shift;
use App\Services\AlertMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Missed check-in alert (Haroon, 2026-12-06).
 *
 * Shift start ke 1 ghante baad bhi jis employee ne In punch nahi
 * lagaya, use yeh alert jata hai — sirf use, ek din mein ek dafa.
 * Leave / holiday / weekly off / joining se pehle ka din ho to
 * alert BILKUL nahi banta (woh faisla MissedCheckinReminder mein
 * hai, yahan nahi).
 *
 * In-app ONLY (database channel) — email twin AlertMailer se jata
 * hai (MissedPunchAlerter), aur us ka jawab ('sent' | 'smtp_off'
 * | ...) is notification mein darj hai, taake employee dekhe email
 * ka kya bana — kabhi chhup kar "sent" nahi likha jata.
 */
class MissedCheckinNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Employee $employee,
        public Shift $shift,
        public Carbon $triggerAt,
        public string $emailStatus = 'smtp_off', // AlertMailer status: sent | disabled | smtp_off | no_recipients | failed
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $start = $this->triggerAt->copy()->subHour()->format('h:i A');
        $emailText = AlertMailer::statusText($this->emailStatus);

        $message = "Aapki shift aaj {$start} par shuru hui thi aur aapne abhi tak check-in (In punch) nahi lagaya. "
            .'Agar aap kaam par aaye hain to foran machine par attendance lagayein; '
            .'agar bhool gaye hon to punch correction (missed-punch) request bhejein. '
            ."(Email: {$emailText}.)";

        return [
            'type' => 'missed_checkin',
            'employee_id' => $this->employee->employee_id,
            'shift_name' => $this->shift->name,
            'shift_date' => $this->triggerAt->toDateString(),
            'trigger_at' => $this->triggerAt->toDateTimeString(),
            'email_status' => $this->emailStatus,
            'action_url' => route('punch-corrections.create'),
            'message' => $message,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
