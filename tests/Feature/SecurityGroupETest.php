<?php

namespace Tests\Feature;

use App\Models\AutoCheckoutSetting;
use App\Models\RolePermission;
use App\Services\DeviceSettings;
use App\Services\EmailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Security audit Group E (Q10 + Q11 + Q12, 2026-12-08).
 *
 * Run: php artisan test --filter=SecurityGroupETest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 *
 * Yeh tests sirf Group E ke fixes check karte hain - caching,
 * staging/Redis templates, SMTP timeout aur subprocess timeout.
 * pg_dump / psql khud yahan nahi chalte (PostgreSQL test DB mein
 * nahi hai); un ka timeout code review + BackupRestoreRoundTripTest
 * (SQLite round trip) se cover hai.
 */
class SecurityGroupETest extends TestCase
{
    use RefreshDatabase;
    /** Q12 MUST-FIX: SMTP timeout default 10 second hai. */
    public function test_smtp_timeout_defaults_to_ten_seconds(): void
    {
        $this->assertSame(10, config('mail.mailers.smtp.timeout'));
    }

    /**
     * Q11 hardening: LOG_LEVEL default warning hai, debug NAHI.
     * Config value yahan source se check hoti hai - test .env mein
     * LOG_LEVEL=debug ho sakta hai (laptop template), is liye
     * config() value default NAHI batati; config file ka default
     * hi asal hardening hai.
     */
    public function test_log_level_default_is_warning_not_debug(): void
    {
        $contents = (string) file_get_contents(base_path('config/logging.php'));

        $this->assertStringContainsString("env('LOG_LEVEL', 'warning')", $contents);
        $this->assertStringNotContainsString("env('LOG_LEVEL', 'debug')", $contents);
    }

    /** Q10: EmailSettings all() file ko ek dafa parhta hai, har call par NAHI. */
    public function test_email_settings_cached_until_forget_cache(): void
    {
        EmailSettings::save(['mail_from_name' => 'First Name']);

        $this->assertSame('First Name', EmailSettings::all()['mail_from_name']);

        // File seedha badlo (save ke baghair) - cached value hi
        // milegi, nayi file NAHI parhi jayegi.
        file_put_contents(
            EmailSettings::path(),
            json_encode(['mail_from_name' => 'Second Name'], JSON_PRETTY_PRINT).PHP_EOL
        );
        $this->assertSame('First Name', EmailSettings::all()['mail_from_name']);

        // Cache bhoolne ke baad nayi file parhi jati hai.
        EmailSettings::forgetCache();
        $this->assertSame('Second Name', EmailSettings::all()['mail_from_name']);
    }

    /** Q10: EmailSettings save() cache clear karta hai. */
    public function test_email_settings_save_clears_cache(): void
    {
        EmailSettings::save(['mail_from_name' => 'Old Name']);
        $this->assertSame('Old Name', EmailSettings::all()['mail_from_name']);

        EmailSettings::save(['mail_from_name' => 'New Name']);
        $this->assertSame('New Name', EmailSettings::all()['mail_from_name']);
    }

    /** Q10: AutoCheckoutSetting effective() ek query se zyada NAHI chalata. */
    public function test_auto_checkout_effective_runs_one_query_for_repeated_calls(): void
    {
        AutoCheckoutSetting::singleton()->update(['is_enabled' => true, 'grace_minutes' => 30]);

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        $this->assertTrue(AutoCheckoutSetting::isEnabled());
        $this->assertSame(30, AutoCheckoutSetting::graceMinutes());
        $this->assertSame(['is_enabled' => true, 'grace_minutes' => 30], AutoCheckoutSetting::effective());

        $this->assertSame(1, $queries);
    }

    /** Q10: AutoCheckoutSetting row save par cache clear hota hai. */
    public function test_auto_checkout_save_clears_effective_cache(): void
    {
        $row = AutoCheckoutSetting::singleton();
        $this->assertFalse(AutoCheckoutSetting::isEnabled());

        $row->update(['is_enabled' => true, 'grace_minutes' => 15]);

        $this->assertTrue(AutoCheckoutSetting::isEnabled());
        $this->assertSame(15, AutoCheckoutSetting::graceMinutes());
    }

    /** Q10: AutoCheckoutSetting row na ho to OFF defaults milte hain. */
    public function test_auto_checkout_effective_defaults_off_without_row(): void
    {
        $this->assertSame(['is_enabled' => false, 'grace_minutes' => 0], AutoCheckoutSetting::effective());
    }

    /** Q10: DeviceSettings all() cross-request cache save par clear hota hai. */
    public function test_device_settings_save_clears_cached_values(): void
    {
        DeviceSettings::save(['offline_threshold_minutes' => 45]);
        $this->assertSame(45, DeviceSettings::all()['offline_threshold_minutes']);

        DeviceSettings::save(['offline_threshold_minutes' => 20]);
        $this->assertSame(20, DeviceSettings::all()['offline_threshold_minutes']);
    }

    /** Q10: DeviceSettings file seedha badle to cache clear hone tak purani value milti hai. */
    public function test_device_settings_cached_until_forget_cache(): void
    {
        DeviceSettings::save(['offline_threshold_minutes' => 45]);
        $this->assertSame(45, DeviceSettings::all()['offline_threshold_minutes']);

        file_put_contents(
            DeviceSettings::path(),
            json_encode(['offline_threshold_minutes' => 99], JSON_PRETTY_PRINT).PHP_EOL
        );
        $this->assertSame(45, DeviceSettings::all()['offline_threshold_minutes']);

        DeviceSettings::forgetCache();
        $this->assertSame(99, DeviceSettings::all()['offline_threshold_minutes']);
    }

    /** Q10: RolePermission effectiveValues save par clear hota hai. */
    public function test_role_permission_effective_values_cleared_by_set_grants(): void
    {
        $this->assertTrue(RolePermission::effectiveValues('hr')['manage-employee-records']);

        RolePermission::setGrants('hr', ['manage-employee-records' => false]);
        $this->assertFalse(RolePermission::effectiveValues('hr')['manage-employee-records']);

        RolePermission::setGrants('hr', ['manage-employee-records' => true]);
        $this->assertTrue(RolePermission::effectiveValues('hr')['manage-employee-records']);
    }

    /** Q10: RolePermission cache seedha DB badle to forgetCache tak purani value deta hai. */
    public function test_role_permission_effective_values_cached_until_forget_cache(): void
    {
        RolePermission::setGrants('hr', ['manage-employee-records' => false]);
        $this->assertFalse(RolePermission::effectiveValues('hr')['manage-employee-records']);

        RolePermission::query()
            ->where('role', 'hr')
            ->where('permission', 'manage-employee-records')
            ->update(['granted' => true]);

        $this->assertFalse(RolePermission::effectiveValues('hr')['manage-employee-records']);

        RolePermission::forgetCache();
        $this->assertTrue(RolePermission::effectiveValues('hr')['manage-employee-records']);
    }

    /** Q10 + Q11: production template Redis + MAIL_TIMEOUT rakhta hai. */
    public function test_production_template_uses_redis_and_mail_timeout(): void
    {
        $contents = (string) file_get_contents(base_path('.env.production.example'));

        $this->assertStringContainsString('CACHE_STORE=redis', $contents);
        $this->assertStringContainsString('SESSION_DRIVER=redis', $contents);
        $this->assertStringContainsString('MAIL_TIMEOUT=10', $contents);
        $this->assertStringContainsString('DB_CACHE_CONNECTION=pgsql_cache', $contents);
    }

    /** Q11: staging template production jaisa hai, staging DB/URL ke saath. */
    public function test_staging_template_exists_with_staging_env_and_database(): void
    {
        $path = base_path('.env.staging.example');
        $this->assertFileExists($path);

        $contents = (string) file_get_contents($path);

        $this->assertStringContainsString('APP_ENV=staging', $contents);
        $this->assertStringContainsString('DB_DATABASE=uni_attendance_staging', $contents);
        $this->assertStringNotContainsString('APP_ENV=production', $contents);
        $this->assertStringNotContainsString('DB_DATABASE=uni_attendance'."\n", $contents);
        $this->assertStringContainsString('CACHE_STORE=redis', $contents);
        $this->assertStringContainsString('MAIL_TIMEOUT=10', $contents);
    }

    /** Q11: DEPLOY.md staging + Redis fallback document karta hai. */
    public function test_deploy_documents_staging_and_redis_fallback(): void
    {
        $contents = (string) file_get_contents(base_path('DEPLOY.md'));

        $this->assertStringContainsString('.env.staging.example', $contents);
        $this->assertStringContainsString('DB_CACHE_CONNECTION=pgsql_cache', $contents);
        $this->assertStringContainsString('MAIL_TIMEOUT=10', $contents);
    }

    /** Q12: backup/restore subprocesses Symfony Process + 600s timeout use karte hain. */
    public function test_backup_and_restore_use_symfony_process_with_timeout(): void
    {
        foreach (['app/Console/Commands/BackupDatabase.php', 'app/Console/Commands/RestoreDatabase.php'] as $file) {
            $contents = (string) file_get_contents(base_path($file));

            $this->assertStringContainsString('Symfony\Component\Process\Process', $contents);
            $this->assertStringContainsString('setTimeout(600)', $contents);
            $this->assertStringNotContainsString('proc_open(', $contents);
            $this->assertStringNotContainsString('stream_get_contents(', $contents);
        }
    }
}
