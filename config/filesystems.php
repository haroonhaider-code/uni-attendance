<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // Team 2 (2026-12-15): serve band hai. Pehle yeh signed
            // /storage/{path} route kholta tha, jo zaroorat hi nahi
            // thi: photo apne authenticated route se milti hai aur
            // koi temporary URL istemal nahi hota. Band surface
            // hi mehfooz surface hai.
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        // Security fix (Haroon, 2026-12-06 - D4): backup:database
        // storage/app/backups mein likhta hai, lekin Backup UI
        // storage/app/private/backups padhti thi (local disk ka
        // 'backups' folder) - UI hamesha khaali dikhati thi jabke
        // backups maujood the. Yeh disk dono ko ek hi jagah par
        // laata hai: command, UI, aur maker-checker restore sab
        // yahi disk istemal karte hain.
        'backups' => [
            'driver' => 'local',
            'root' => storage_path('app/backups'),
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Q8 (security audit 2026-12-08): yahan links KHAALI hain,
    | jaan boojh kar - entry delete karna kaafi NAHI tha, kyunke
    | Laravel ka framework default (vendor/laravel/framework/
    | config/filesystems.php) aur storage:link ka fallback dono
    | public/storage link wapas le aate hain. Khaali array ka
    | matlab hai storage:link kuch nahi banata. Ab photos private
    | disk par hain aur yahan koi link define nahi, to photo
    | public nahi ho sakti.
    | Yeh config sirf link list hai - koi file serve nahi karti.
    |
    */

    'links' => [],

];
