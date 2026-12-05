<?php

// Yeh file session ki setting rakhti hai —
// login session kahan save ho, kab khatam ho, aur cookie kitni mehfooz ho.
use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Session Driver — session kahan save ho
    |--------------------------------------------------------------------------
    |
    | Session data kahan rakha jaye — file, cookie, database, redis waghera.
    | CUSTOM: default 'database' hai — sessions database ki `sessions`
    | table mein rehte hain. Laptop par wohi SQLite file hai, is liye
    | session writes bhi attendance reads se takrate hain (database.php
    | wala note dekho). Server par PostgreSQL se yeh masla khatam hoga.
    |
    */

    'driver' => env('SESSION_DRIVER', 'database'),

    /*
    |--------------------------------------------------------------------------
    | Session Lifetime — session kab khatam ho
    |--------------------------------------------------------------------------
    |
    | Session kitne minute idle rehne ke baad khatam ho — default 120 minute
    | (2 ghante). Lamba waqt convenience deta hai, chhota waqt security;
    | 120 dono ka balance hai. Browser band karne par khatam karna ho to
    | expire_on_close dekho.
    |
    */

    'lifetime' => (int) env('SESSION_LIFETIME', 120),

    // Browser band karte hi session khatam ho ya nahi — false hai, matlab browser band karne par session rehta hai.
    'expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', false),

    /*
    |--------------------------------------------------------------------------
    | Session Encryption — session data encrypt ho ya nahi
    |--------------------------------------------------------------------------
    |
    | ON ho to session data store karne se pehle encrypt hota hai — Laravel
    | khud karta hai, istemal waise hi rehta hai. Yahan OFF hai (false),
    | kyunke database local/on-premise hai.
    |
    */

    'encrypt' => env('SESSION_ENCRYPT', false),

    /*
    |--------------------------------------------------------------------------
    | Session File Location — file driver ki jagah
    |--------------------------------------------------------------------------
    |
    | 'file' driver ho to session files disk par yahan rakhi jati hain.
    | Default driver database hai, is liye yeh setting abhi istemal
    | nahi ho rahi.
    |
    */

    'files' => storage_path('framework/sessions'),

    /*
    |--------------------------------------------------------------------------
    | Session Database Connection — sessions kis connection par
    |--------------------------------------------------------------------------
    |
    | 'database' ya 'redis' driver ho to sessions kis database connection
    | par hon — yeh database.php wale connections se match karna chahiye.
    | Yahan unset hai, matlab default connection istemal hota hai.
    |
    */

    'connection' => env('SESSION_CONNECTION'),

    /*
    |--------------------------------------------------------------------------
    | Session Database Table — sessions kis table mein
    |--------------------------------------------------------------------------
    |
    | 'database' driver ho to sessions kis table mein hon — default
    | 'sessions' hai. Table badalni ho to yahan naam badlo.
    | `sessions` table migration se banti hai — is ke baghair login kaam nahi karega.
    |
    */

    'table' => env('SESSION_TABLE', 'sessions'),

    /*
    |--------------------------------------------------------------------------
    | Session Cache Store — cache wala session kahan rakhe
    |--------------------------------------------------------------------------
    |
    | Cache se chalne wale session backends (dynamodb, memcached, redis)
    | ke liye kaunsa cache store istemal ho — cache.php wale stores se
    | match karna chahiye. Default driver database hai, is liye yeh
    | setting abhi istemal nahi ho rahi.
    |
    */

    'store' => env('SESSION_STORE'),

    /*
    |--------------------------------------------------------------------------
    | Session Sweeping Lottery — purani sessions kab saaf hon
    |--------------------------------------------------------------------------
    |
    | Kuch drivers ko purani sessions khud saaf karni hoti hain — har request
    | par 100 mein se 2 dafa safai hoti hai. Default odds 2/100 hain.
    |
    */

    'lottery' => [2, 100],

    /*
    |--------------------------------------------------------------------------
    | Session Cookie Name — session cookie ka naam
    |--------------------------------------------------------------------------
    |
    | Session cookie ka naam — app ke naam se banta hai (slug + '-session').
    | Aam tor par badalne ki zaroorat nahi; naam badalne se security
    | mein koi khaas farq nahi parta.
    |
    */

    'cookie' => env(
        'SESSION_COOKIE',
        Str::slug((string) env('APP_NAME', 'laravel')).'-session'
    ),

    /*
    |--------------------------------------------------------------------------
    | Session Cookie Path — cookie kis path par chale
    |--------------------------------------------------------------------------
    |
    | Cookie kis path ke liye valid ho — aam tor par app ki root ('/'),
    | matlab poori app par. Zaroorat ho to yahan badla ja sakta hai.
    |
    */

    'path' => env('SESSION_PATH', '/'),

    /*
    |--------------------------------------------------------------------------
    | Session Cookie Domain — cookie kis domain par chale
    |--------------------------------------------------------------------------
    |
    | Cookie kis domain aur subdomains par valid ho — default root domain
    | hai, subdomains nahi. Aam tor par badalne ki zaroorat nahi hoti.
    |
    */

    'domain' => env('SESSION_DOMAIN'),

    /*
    |--------------------------------------------------------------------------
    | HTTPS Only Cookies — cookie sirf HTTPS par
    |--------------------------------------------------------------------------
    |
    | ON ho to session cookie sirf HTTPS connection par wapas bheji jati hai
    | — HTTP par cookie nahi jati, is liye beech mein koi parh nahi sakta.
    | TODO: confirm karna hai — server par SESSION_SECURE_COOKIE=true hai (HTTPS par lazmi hai).
    |
    */

    'secure' => env('SESSION_SECURE_COOKIE'),

    /*
    |--------------------------------------------------------------------------
    | HTTP Access Only — JavaScript cookie parh sake ya nahi
    |--------------------------------------------------------------------------
    |
    | ON (true) ho to JavaScript cookie ki value nahi parh sakti — cookie
    | sirf HTTP se milti hai. Is se XSS attack se bachao hota hai.
    | Ise OFF mat karo.
    |
    */

    'http_only' => env('SESSION_HTTP_ONLY', true),

    /*
    |--------------------------------------------------------------------------
    | Same-Site Cookies — cross-site request par cookie ka rawaiya
    |--------------------------------------------------------------------------
    |
    | Cross-site request par cookie kaise behave kare — CSRF attack se
    | bachao ke liye hai. Default "lax" hai, jo mehfooz cross-site
    | requests ki ijazat deta hai.
    | 'strict' sab se sakht hai (cross-site par cookie kabhi nahi jati);
    | 'none' ke saath 'secure' bhi lazmi hota hai.
    |
    | Supported: "lax", "strict", "none", null
    |
    */

    'same_site' => env('SESSION_SAME_SITE', 'lax'),

    /*
    |--------------------------------------------------------------------------
    | Partitioned Cookies — cookie top-level site se bandhi ho
    |--------------------------------------------------------------------------
    |
    | ON ho to cookie cross-site context mein top-level site se bandh jati hai.
    | Browser partitioned cookie sirf tab manta hai jab "secure" ho aur
    | Same-Site "none" ho. Yahan OFF hai.
    |
    */

    'partitioned' => env('SESSION_PARTITIONED_COOKIE', false),

    /*
    |--------------------------------------------------------------------------
    | Session Serialization — session data kis tarah save ho
    |--------------------------------------------------------------------------
    |
    | Session data JSON mein save hota hai (default). "php" karne se PHP
    | objects bhi save ho jate hain, lekin agar APP_KEY leak ho jaye to
    | "gadget chain" attack ka rasta khul jata hai — is liye JSON hi
    | rakho. JSON mein sirf simple values save hoti hain — objects nahi.
    | Supported: "json", "php".
    |
    */

    'serialization' => 'json',

];
