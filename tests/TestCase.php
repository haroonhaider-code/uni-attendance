<?php

namespace Tests;

use App\Models\AutoCheckoutSetting;
use App\Models\Delegation;
use App\Models\RolePermission;
use App\Models\UserPermission;
use App\Providers\AppServiceProvider;
use App\Services\DeviceSettings;
use App\Services\EmailSettings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * On-disk settings JSON files stashed before the test (if any),
     * keyed by path - restored verbatim in tearDown().
     *
     * @var array<string, string>
     */
    private array $stashedSettingsJson = [];

    /**
     * M-20 (2026-12-07, test isolation): is test ka apna backup
     * folder (system temp ke andar, har test ke liye alag). Tests
     * pehle asal storage/app/backups share karte the - ek test ki
     * .enc file doosre test ki list mein aa jati thi, aur retention
     * (last 7) kabhi kabhi abhi likhi file ko bhi prune kar deta
     * tha. Ab har test apne folder mein likhta hai, aur tearDown
     * poora folder delete kar deta hai - koi .enc file kabhi
     * agle test tak nahi pahunchti, aur Haroon ke asal backups
     * ko test haath bhi nahi lagata. Ye sirf tests ke liye hai -
     * production mein backups disk ka default path hi rehta hai.
     */
    protected string $testBackupDir = '';

    /** Is test ka backup folder (commands, UI aur tests - sab yahi padhte hain). */
    protected function backupDir(): string
    {
        return $this->testBackupDir !== ''
            ? $this->testBackupDir
            : (string) config('filesystems.disks.backups.root');
    }

    protected function setUp(): void
    {
        parent::setUp();

        // M-20: har test ko apna khaali backup folder - upar dekho.
        $this->testBackupDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'uni-attendance-backups-'.uniqid('', true);
        if (! is_dir($this->testBackupDir)) {
            mkdir($this->testBackupDir, 0755, true);
        }
        config(['filesystems.disks.backups.root' => $this->testBackupDir]);

        // Security fix (Haroon, 2026-12-06 - D1): backup:database
        // BACKUP_ENCRYPTION_KEY ke baghair backup likhta hi nahi
        // (refuse + FAILURE). Tests mein backup chalane ke liye
        // yahan ek FIXED test key lagti hai - sirf tests ke liye,
        // asal key Haroon .env mein lagayega. Jo test key-unset
        // behaviour check karta hai, woh khud config override kare.
        config(['app.backup_encryption_key' => 'base64:'.base64_encode(str_repeat('t', 32))]);

        // The settings JSON files live on DISK (storage/app), not in
        // the :memory: test DB, so RefreshDatabase never resets them.
        // A test that POSTs to email-settings.update without the
        // toggle fields would otherwise persist them OFF and poison
        // every later alert test ('disabled' instead of 'smtp_off' -
        // live failure, full run 2026-12-06 at HEAD 062d0f30, only
        // when the coverage test ran before the alert tests).
        // Stash + remove them so every test starts from the
        // documented defaults (all alert toggles ON).
        foreach ([EmailSettings::path(), DeviceSettings::path()] as $path) {
            if (is_file($path)) {
                $this->stashedSettingsJson[$path] = (string) file_get_contents($path);
                @unlink($path);
            }
        }
        DeviceSettings::forgetCache();
        // Security audit Q10 (2026-12-08): EmailSettings ka static
        // cache aur AutoCheckoutSetting ka effective cache bhi har
        // test se pehle khaali - RefreshDatabase agle test ko nayi
        // database deta hai, purani cached value NAHI chalegi.
        EmailSettings::forgetCache();
        AutoCheckoutSetting::forgetCache();
        // Role Rights / per-user rights (Haroon, 2026-12-06): the
        // permission lookups are cached per request (static) - a
        // test that writes a row and another that reads it run in
        // the same process, so the cache must start empty here
        // (and the models clear it on every write too).
        RolePermission::forgetCache();
        UserPermission::forgetCache();
        Delegation::forgetCache();
        // Same leak as the permission caches above: the Security
        // department id is cached statically in AppServiceProvider
        // and RefreshDatabase gives the next test a different id.
        AppServiceProvider::forgetSecurityDepartmentIdCache();
    }

    protected function tearDown(): void
    {
        // Put the real files back exactly as they were, so tests
        // never eat Haroon's saved planned SMTP/device settings -
        // and delete any file a test created when none existed.
        foreach ($this->stashedSettingsJson as $path => $contents) {
            file_put_contents($path, $contents);
        }
        foreach ([EmailSettings::path(), DeviceSettings::path()] as $path) {
            if (! array_key_exists($path, $this->stashedSettingsJson) && is_file($path)) {
                @unlink($path);
            }
        }
        DeviceSettings::forgetCache();
        EmailSettings::forgetCache();
        AutoCheckoutSetting::forgetCache();

        // M-20: is test ka backup folder poora delete - .enc file
        // ho ya safety copy, kuch bhi agle test tak nahi rehta.
        // (File facade yahan sirf test ke temp folder ke liye hai.)
        if ($this->testBackupDir !== '' && is_dir($this->testBackupDir)) {
            \Illuminate\Support\Facades\File::deleteDirectory($this->testBackupDir);
        }

        parent::tearDown();
    }
}
