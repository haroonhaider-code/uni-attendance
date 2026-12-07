<?php

namespace App\Notifications;

use App\Models\Employee;
use App\Models\Shift;
use App\Services\AlertMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Missed check-out alert (Haroon, 2026-12-06).
 *
 * Jab AutoCheckoutService kisi employee ko auto check-out karta hai
 * (In tha, Out nahi, shift end + grace guzar gaya), to usi waqt
 * yeh alert jata hai - sirf us employee ko, us shift-day mein ek
 * dafa. Auto check-out punch mein KOI tabdeeli nahi: waqt end +
 * grace hi rehta hai, note aur audit waisi hi.
 *
 * ZAROORI BAAT (Haroon ka event-day sawal): alert SAAR mein kahe
 * ke agar employee auto check-out ke BAAD bhi kaam kar raha tha to
 * use PUNCH CORRECTION request bhejni hai - dobara Out punch NAHI
 * lag sakta (AttendancePunchController doosra Out mana karta hai:
 * "latest punch ... is already an Out"). Warna 19:00–23:30 ka kaam
 * OT mein ZERO gina jata, kyun ke OT aakhri Out se banta hai.
 * Is liye message mein "dobara Out lagayein" kabhi nahi likha -
 * sirf correction request ka rasta.
 *
 * In-app ONLY (database channel) - email twin AlertMailer se jata
 * hai (MissedPunchAlerter), aur us ka jawab is notification mein
 * darj hai, kabhi chhup kar "sent" nahi.
 */
class MissedCheckoutNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Employee $employee,
        public Shift $shift,
        public Carbon $shiftDay,
        public Carbon $checkoutAt,
        public int $graceMinutes,
        public string $emailStatus = 'smtp_off', // AlertMailer status: sent | disabled | smtp_off | no_recipients | failed
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $when = $this->checkoutAt->format('d M Y, h:i A');
        $graceText = $this->graceMinutes > 0 ? "shift end + {$this->graceMinutes} min grace" : 'shift end (no grace)';
        $emailText = AlertMailer::statusText($this->emailStatus);

        $message = "System ne aapko {$when} par auto check-out kar diya ({$graceText}). "
            .'Agar aap is ke baad bhi kaam kar rahe thay to punch correction request bhejein taake aapka overtime zaya na ho - '
            .'dobara Out punch nahi lag sakta. '
            ."(Email: {$emailText}.)";

        return [
            'type' => 'missed_checkout',
            'employee_id' => $this->employee->employee_id,
            'shift_name' => $this->shift->name,
            'shift_day' => $this->shiftDay->toDateString(),
            'checkout_time' => $this->checkoutAt->toDateTimeString(),
            'grace_minutes' => $this->graceMinutes,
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
