<?php

namespace Tests\Feature;

use App\Console\Commands\BackupDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class IntegrationReview20261215Test extends TestCase
{
    public function test_backup_table_list_covers_approval_role_and_alert_tables(): void
    {
        // Roman Urdu: backup completeness list mein approval, delegation,
        // role aur alert tables lazmi hon - warna incomplete dump bhi
        // "complete" pass ho jata tha (Team 6 review, 2026-12-15).
        $tables = BackupDatabase::appTableNames();

        foreach (['approval_requests', 'delegations', 'device_ingestion_logs', 'leaver_checklists', 'role_permissions', 'role_templates', 'sent_attendance_alerts', 'user_permissions'] as $table) {
            $this->assertContains($table, $tables, "Backup table list missing: {$table}");
        }
    }

    public function test_backup_and_restore_share_one_overlap_lock(): void
    {
        // Roman Urdu: backup aur restore ek hi lock istemal karen taake
        // dono parallel chal kar database file race na karen.
        $lock = Cache::lock('backup-or-restore-running', 60);
        $this->assertTrue($lock->acquire());

        try {
            $this->artisan('backup:database')->assertExitCode(1);
        } finally {
            $lock->release();
        }
    }

    public function test_composer_setup_never_rotates_existing_app_key(): void
    {
        // Roman Urdu: setup dobara chalane se APP_KEY rotate nahi honi
        // chahiye, warna encrypted data aur sessions toot jate hain.
        $composer = json_decode(file_get_contents(base_path('composer.json')), true);
        $setup = implode("\n", $composer['scripts']['setup']);

        $this->assertStringContainsString('APP_KEY already set', $setup);
        $this->assertStringContainsString('ADMIN_PASSWORD', $setup);
    }
}
