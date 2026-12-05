<?php

// Yeh file: ek attendance punch ka record — device se aaya check-in/check-out,
// ya manual/correction/auto check-out punch. Employee se judi hai.
// Punch ki verification (thumb/card) aur source yahan se pehchane jate hain.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * AttendancePunch — ek punch ka record.
 * Har row ek employee ki ek check-in ya check-out hai, jo device se aayi ho
 * ya manual/correction/auto check-out se bani ho.
 */
class AttendancePunch extends Model
{
    // 'verification_factors' / 'verification_status' mass-assignable NAHI hain —
    // verification ek trust wala faisla hai, form ka field nahi: value sirf
    // explicit assignment se set hoti hai, usi jagah jahan usay check kiya gaya
    // (device ingestion, auto check-out, manual/correction punch), bilkul
    // decision models ke 'status' ki tarah. Eloquent fill() non-fillable keys
    // ko chup-chap gira deta hai, is liye har create() site inhen create()
    // ke baad explicit assign karti hai.
    // Yeh fields form se kabhi nahi aate — sirf code se set hote hain.
    protected $fillable = [
        'employee_id',
        'punch_time',
        'punch_type',
        'source',
        'device_serial',
        'note',
    ];

    // punch_time ka datetime cast hai — taake $punch->punch_time seedha Carbon
    // instance mile. Cast na ho to har jagah Carbon::parse() karna parta hai,
    // jaise DashboardController::mySummary() / todayStats() mein pehle hota tha.
    // Ab Carbon instance seedha milta hai.
    protected $casts = [
        'punch_time' => 'datetime',
    ];

    /**
     * Device ne is punch ke liye jo factors report kiye, array ki soorat mein
     * (database mein comma-separated store hote hain, masalan "fingerprint,card"; khaali ho to khaali array).
     */
    public function verificationFactorsArray(): array
    {
        $raw = trim((string) ($this->verification_factors ?? ''));

        return $raw === '' ? [] : array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    /** verification_status ka insani label (migration 000006 dekhein). */
    public function verificationStatusLabel(): string
    {
        return match ($this->verification_status) {
            'verified' => 'Verified',
            'incomplete' => 'Incomplete — dual verification required',
            'not_applicable' => 'Not applicable (manual punch)',
            default => '—',
        };
    }

    /**
     * Kya yeh auto check-out punch hai? source 'auto' ka matlab hai system ne
     * shift end par employee ko khud check-out kar diya — yeh kabhi biometric
     * punch nahi hota.
     */
    public function isAutoCheckout(): bool
    {
        return $this->source === 'auto';
    }

    /**
     * Punch source ka insani label. 'auto' ko "Auto check-out" dikhaya jata hai —
     * wohi label jo employee My Record par aur Punches list mein dekhta hai,
     * taake auto check-out ko kabhi thumb punch samajh na liya jaye. Baaki
     * sources ke labels bhi yahin se aate hain.
     */
    public function sourceLabel(): string
    {
        return match ($this->source) {
            'biometric' => 'Biometric',
            'mobile' => ! empty($this->note) && str_starts_with((string) $this->note, 'Punch correction')
                ? 'Correction'
                : (! empty($this->note) && str_starts_with((string) $this->note, 'HR correction') ? 'Manual (HR correction)' : 'Mobile'),
            'csv_import' => 'CSV Import',
            'manual' => 'Manual (HR correction)',
            'correction' => 'Correction',
            'auto' => 'Auto check-out',
            default => ucfirst(str_replace('_', ' ', (string) $this->source)),
        };
    }

    /** Is punch ka employee (employees.employee_id se link). */
    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'employee_id');
    }

    /**
     * Woh device jis ne yeh punch record kiya — serial se match hota hai
     * (punches.device_serial -> devices.serial). Manual / correction / CSV
     * punch ke liye null hota hai, kyunke un ke paas koi serial nahi hota.
     */
    public function device()
    {
        return $this->belongsTo(Device::class, 'device_serial', 'serial');
    }
}
