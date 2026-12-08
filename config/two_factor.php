<?php

return [

    /*
     * Two-factor enforcement (security audit Q6, 2026-12-08).
     *
     * Kaun se roles ko 2FA lazmi hai: TWO_FACTOR_ENFORCE_ROLES env
     * mein comma se alag karke likho, masalan admin,hr,it. Khali
     * matlab OFF - kisi par force nahi, sirf wohi challenge lagta
     * hai jisne khud 2FA confirm kiya ho (pehle wala behavior).
     *
     * Yeh flag sirf tab lagana jab enforced roles ke users pehle
     * se 2FA enroll kar chuke hon. Bina enroll kiye user ko lockout
     * NAHI hota - woh 2FA setup page par bheja jata hai aur wahan
     * se enroll kar sakta hai - phir bhi sahi tartib yahi hai:
     * PEHLE enroll karo, PHIR flag lagao. 'admin' likhne par
     * super_admin bhi enforced hota hai (super_admin bhi admin hai).
     *
     * Yeh config enforcement ka switch hai, 2FA mechanism ka nahi:
     * TOTP / challenge / recovery codes pehle jaise hi chalte hain.
     */
    'enforce_roles' => array_values(array_filter(array_map(
        fn ($role) => mb_strtolower(trim((string) $role)),
        explode(',', (string) env('TWO_FACTOR_ENFORCE_ROLES', ''))
    ))),

];
