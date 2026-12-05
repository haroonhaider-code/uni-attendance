<?php

// Yeh file app ki bunyadi setting rakhti hai — naam, environment, timezone,
// aur .env se aane wale khaas passwords/paths (admin password, demo login, backup path).
return [

    /*
    |--------------------------------------------------------------------------
    | Application Name — app ka naam
    |--------------------------------------------------------------------------
    |
    | App ka naam — notification ya UI mein jahan app ka naam dikhana ho,
    | wahan yahi istemal hota hai. Default 'Biometric Attendance' hai,
    | .env mein APP_NAME se badla ja sakta hai.
    |
    */

    'name' => env('APP_NAME', 'Biometric Attendance'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment — app kis mahol mein chal rahi hai
    |--------------------------------------------------------------------------
    |
    | Yeh batata hai ke app local hai ya production — is se mukhtalif
    | services ki setting badal sakti hai. Value .env mein APP_ENV
    | se aati hai.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode — ghalti ki tafseel dikhani hai ya nahi
    |--------------------------------------------------------------------------
    |
    | Debug ON ho to har error par tafseeli message aur stack trace dikhta hai;
    | OFF ho to sirf aam error page. Production par OFF rehna chahiye,
    | warna andar ki maloomat bahar aa jati hai.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL — app ka asal URL
    |--------------------------------------------------------------------------
    |
    | Console/Artisan ko sahi URL banane ke liye chahiye — app ki root
    | yahan set karo taake command se bane links theek hon.
    | Value .env mein APP_URL se aati hai.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone — app ka waqt
    |--------------------------------------------------------------------------
    |
    | CUSTOM: 'Asia/Karachi' — Pakistan ka waqt. Saare punch, report aur
    | leave ke waqt isi mein gine jate hain; UTC hota to hazri ke waqt
    | ghalat hote. Laravel stock default UTC hai — yahan jan-boojh kar badla gaya hai.
    |
    */

    'timezone' => 'Asia/Karachi',

    // Admin login ka password, .env (ADMIN_PASSWORD) se — seeder mein seedha env() mat parho:
    // `config:cache` ke baad env() config files ke bahar null deta hai, to cached-config server
    // par seeding karte hue login user hi na banta (Panel Round 1, P2 #3).
    // Kyun: admin login na bana to app mein koi andar hi nahi aa sakta.
    'admin_password' => env('ADMIN_PASSWORD'),

    // Demo Department Head login ka password, .env (DEMO_MANAGER_PASSWORD) se — seeder mein
    // seedha env() mat parho (admin_password wala hi config:cache rule).
    // DatabaseSeeder is se demo department_manager login banata hai (head@uni.local, Computing Labs).
    // Sirf demo/testing ke liye hai — asal Head ka account alag se banta hai.
    // Optional: unset ho to demo login warning ke saath skip ho jata hai
    // aur seeding phir bhi kamyab hoti hai.
    'demo_manager_password' => env('DEMO_MANAGER_PASSWORD'),

    // Off-site backup copy (optional, Panel P1): BACKUP_SECONDARY_PATH .env mein set ho to
    // backup:database finished backup ki copy wahan bhi karta hai (doosri disk / mounted share).
    // Unset ho to sirf local backup hota hai — aur abhi yeh value decide nahi hui.
    'backup_secondary_path' => env('BACKUP_SECONDARY_PATH'),

    // Backup encryption at rest (2026-12-05): when BACKUP_ENCRYPTION_KEY
    // is set in .env, backup:database encrypts the finished backup
    // (AES-256-CBC via BackupEncryption) and backup:restore decrypts
    // it. A dedicated backup key, NOT APP_KEY — rotating APP_KEY must
    // never kill old backups. Unset = plaintext backups + a loud
    // warning on every run. Losing this key means encrypted backups
    // can never be restored — keep it with the off-server .env copy.
    // Format: base64:<44 base64 chars> (32 random bytes).
    'backup_encryption_key' => env('BACKUP_ENCRYPTION_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration — zuban
    |--------------------------------------------------------------------------
    |
    | App ki default zuban — Laravel ki translation/localization isi se
    | chalti hai. Is app mein 'en' hai; .env mein APP_LOCALE se badla ja sakta hai.
    | Fallback aur faker locale bhi yahan hain.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key — khufia data ki chaabi
    |--------------------------------------------------------------------------
    |
    | Laravel ki encryption isi key se hoti hai — 32 character ki random
    | string honi chahiye taake encrypted values mehfooz rahen. Deploy se
    | pehle .env mein APP_KEY set karo; key badli to purana encrypted data nahi khulega.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver — maintenance mode kaise chale
    |--------------------------------------------------------------------------
    |
    | Maintenance mode ko kis driver se control karna hai — "cache" driver
    | se maintenance mode kayi machines par aik saath control hota hai.
    | Supported drivers: "file", "cache", "array".
    | Is app mein default file driver hai.
    | Store .env mein APP_MAINTENANCE_STORE se badla ja sakta hai.
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
