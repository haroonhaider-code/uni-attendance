<?php

namespace Tests;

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
     * keyed by path — restored verbatim in tearDown().
     *
     * @var array<string, string>
     */
    private array $stashedSettingsJson = [];

    protected function setUp(): void
    {
        parent::setUp();

        // The settings JSON files live on DISK (storage/app), not in
        // the :memory: test DB, so RefreshDatabase never resets them.
        // A test that POSTs to email-settings.update without the
        // toggle fields would otherwise persist them OFF and poison
        // every later alert test ('disabled' instead of 'smtp_off' —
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
        // Role Rights / per-user rights (Haroon, 2026-12-06): the
        // permission lookups are cached per request (static) — a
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
        // never eat Haroon's saved planned SMTP/device settings —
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

        parent::tearDown();
    }
}
