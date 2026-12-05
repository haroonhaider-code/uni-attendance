<?php

// Yeh file email ki setting rakhti hai.
// Default mailer 'log' hai, matlab asal email OFF hai; SMTP baad mein decide hoga.
return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer — kaunsa mailer default hai
    |--------------------------------------------------------------------------
    |
    | CUSTOM: default 'log' hai — matlab EMAIL OFF hai. Koi asal email nahi
    | jata; jo mail bhejna ho woh log file mein likha jata hai. Isi liye
    | AlertMailer aur test button kabhi jhoota "sent" nahi dikhate.
    | Jab SMTP decide ho jayega to .env mein MAIL_MAILER badla jayega.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations — saare mailers
    |--------------------------------------------------------------------------
    |
    | Har mailer ki setting yahan hai. Laravel kayi transport drivers deta
    | hai — neeche apna mailer bhi add kar sakte ho.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    | Is waqt sirf 'log' istemal ho raha hai; smtp tab chale ga jab
    | Email Settings se SMTP decide ho jayega. 'failover' mein smtp
    | fail ho to log par chala jata hai — mail kabhi ghayab nahi hota.
    | 'roundrobin' ses aur postmark ke beech baari-baari bhejta hai — abhi istemal nahi ho raha.
    |
    */

    'mailers' => [

        // SMTP mailer: jab SMTP decide ho to yahi chale ga — abhi istemal nahi ho raha.
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        // 'log' mailer: mail log file mein likhta hai — yahi default hai, is liye email OFF hai.
        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'failover',
            'mailers' => [
                'smtp',
                'log',
            ],
            'retry_after' => 60,
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address — mail kis naam se jaye
    |--------------------------------------------------------------------------
    |
    | Saare emails isi address aur naam se jayenge. Default 'hello@example.com'
    | hai — asal mail se pehle .env mein MAIL_FROM_ADDRESS set karna lazmi hai.
    | TODO: confirm karna hai — MAIL_FROM_ADDRESS attendance.cfd@nu.edu.pk par set hai ya nahi.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Laravel')),
    ],

];
