<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * DayHours — rozana Gross / Effective hours ginne ka EK shared tareeqa — DashboardController
 * aur ReportController dono isi ko bulate hain (pehle dono ke paas apni copy thi, aur copies
 * aik dafa alag ho gayi thin, is liye rule ek hi jagah rakha gaya hai).
 *
 * Gross = last Out minus first In (site par guzra poora waqt).
 * Effective = In->Out jodon ke waqt ka jama (asal kaam ka waqt; Out aur agle In ke
 * darmiyan ka waqfa nahi gina jata).
 * Jis Out ke peeche koi khula In nahi, use nazar-andaaz kiya jata hai; jis In ke baad koi
 * Out nahi, woh Effective mein kuch nahi deta aur Gross NULL kar deta hai ('missing_out' =
 * true) — view mein Gross "—" dikhata hai aur "missing Out" likha hota hai, andaza nahi
 * lagaya jata. Aakhri Out pehle In ke barabar ya us se pehle ho (kharab data) to bhi Gross
 * null hota hai.
 * Aakhri In ka joda na ho to Gross null hota hai, chahe pehle Out maujood ho — masalan In
 * 09:00, Out 13:00, In 14:00 aur aakhri Out nahi, to Gross null hai, 4.0 ghante nahi.
 * (Yeh rule is liye hai taake adhoora din kabhi ghalat hours na dikhaye.)
 *
 * Wapas karta hai ['gross' => ?float hours, 'effective' => float hours, 'missing_out' => bool].
 * Hours decimal mein, 1 decimal place, OT ki tarah.
 * (1dp ka matlab hai aik decimal place, masalan 7.5 ghante.)
 *
 * NIGHT-SHIFT WADA: shift-day calendar day NAHI hota. 20:00 se shuru ho kar agle din 04:00
 * par khatam hone wali night shift ka Out AGLE calendar day par hota hai, is liye bulane
 * wale ko agle subah ke Out punches bhi dene hote hain — ya to $nextMorningOuts mein de
 * kar, ya din ko DashboardController::shiftDayKey() / EmployeeController::
 * recordShiftDayKey() se bana kar (dono dopahar 12:00 se pehle ke Out ko pichle din ki night
 * shift ke saath jorte hain) — warna aakhri In ka joda nahi banta, Gross null aur
 * missing_out = true ho jata hai, aur night worker ke hours khamoshi se ghaib ho jate hain.
 * Yeh class jo punches use mile unhe jorti hai, aadhi raat ke paar bhi (Carbon diff), aur jis
 * din ko jor na sake use khamoshi se chhupti nahi — missing_out bata deti hai.
 * (Callers jo punches dete hain, wohi jorte hain — class khud database se kuch nahi leti.)
 *
 * calculate() hi is class ka kaam hai: din ke punches (shift-day group) punch_time ke
 * hisaab se sort karke Gross / Effective gin-ta hai.
 * $nextMorningOuts na diya jaye to sirf $dayPunches ginne jate hain.
 *
 * @param  mixed  $dayPunches  Din ke punches (shift-day group),
 *         punch_time ke hisaab se ascending.
 * @param  mixed  $nextMorningOuts  Agli subah (12:00 se pehle) ke Out punches, aadhi raat
 *         ke baad khatam hone wali night shift ke liye; jore jate hain taake aakhri In subah
 *         ke Out se jur jaye.
 */
class DayHours
{
    /**
     * Din ke punches se Gross / Effective hours ginta hai (poora rule class docblock mein
     * hai). DashboardController aur ReportController bulate hain. Wapas karta hai
     * ['gross' => ?float hours, 'effective' => float hours, 'missing_out' => bool].
     */
    public static function calculate($dayPunches, $nextMorningOuts = null): array
    {
        // Night-shift pairing: bulane wala agle subah ke Outs de to din poora hota hai —
        // aadhi raat ke baad ka Out raat ke aakhri In se Carbon diff se jur jata hai.
        // Jo bulane wale pehle se shift-day key se group karke dete hain, woh yahan kuch
        // nahi dete; dono tareeqe chalte hain.
        // Merge karke dobara punch_time ke hisaab se sort kiya jata hai.
        // (Yeh merge sirf tab hota hai jab $nextMorningOuts khaali na ho.)
        // (Is ke baad neeche wala loop jode banata hai.)
        if ($nextMorningOuts !== null && collect($nextMorningOuts)->isNotEmpty()) {
            $dayPunches = collect($dayPunches)->merge($nextMorningOuts)->sortBy('punch_time')->values();
        }

        $sorted = collect($dayPunches)->sortBy('punch_time')->values();
        $firstIn = $sorted->where('punch_type', 'in')->sortBy('punch_time')->first();
        $lastOut = $sorted->where('punch_type', 'out')->sortByDesc('punch_time')->first();

        $effectiveMinutes = 0;
        $openIn = null;
        foreach ($sorted as $p) {
            if ($p->punch_type === 'in') {
                if ($openIn === null) {
                    $openIn = Carbon::parse($p->punch_time);
                }
            } elseif ($p->punch_type === 'out' && $openIn !== null) {
                $effectiveMinutes += $openIn->diffInMinutes(Carbon::parse($p->punch_time));
                $openIn = null;
            }
        }

        $gross = null;
        // Aakhri In ka joda na ho to Gross null hota hai (oopar wala rule),
        // chahe pehle Out maujood ho.
        if ($firstIn && $lastOut && $openIn === null) {
            $inAt = Carbon::parse($firstIn->punch_time);
            $outAt = Carbon::parse($lastOut->punch_time);
            if ($outAt->gt($inAt)) {
                $gross = round($inAt->diffInMinutes($outAt) / 60, 1);
            }
        }

        return [
            'gross' => $gross,
            'effective' => round($effectiveMinutes / 60, 1),
            'missing_out' => $openIn !== null,
        ];
    }
}
