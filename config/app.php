<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Biometric Attendance'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => 'Asia/Karachi',

    // Admin login password, read from .env - never read env() directly in
    // the seeder: after `config:cache` env() returns null outside config
    // files, so seeding on a cached-config server would silently create
    // no login user (Panel Round 1, P2 #3).
    'admin_password' => env('ADMIN_PASSWORD'),

    // Demo Department Head login password, read from .env - never read
    // env() directly in the seeder (same config:cache rule as
    // admin_password above). Used by DatabaseSeeder for the demo
    // department_manager login (head@uni.local, Computing Labs).
    // Optional: when unset, the demo login is skipped with a warning
    // and seeding still succeeds.
    'demo_manager_password' => env('DEMO_MANAGER_PASSWORD'),

    // Optional off-site backup copy (Panel P1): when BACKUP_SECONDARY_PATH
    // is set in .env, backup:database also copies the finished backup
    // there (a second disk / mounted backup share). Unset = local only.
    'backup_secondary_path' => env('BACKUP_SECONDARY_PATH'),

    // Backup encryption at rest (2026-12-05): when BACKUP_ENCRYPTION_KEY
    // is set in .env, backup:database encrypts the finished backup
    // (AES-256-CBC via BackupEncryption) and backup:restore decrypts
    // it. A dedicated backup key, NOT APP_KEY - rotating APP_KEY must
    // never kill old backups. Unset = plaintext backups + a loud
    // warning on every run. Losing this key means encrypted backups
    // can never be restored - keep it with the off-server .env copy.
    // Format: base64:<44 base64 chars> (32 random bytes).
    'backup_encryption_key' => env('BACKUP_ENCRYPTION_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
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
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache", "array"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
