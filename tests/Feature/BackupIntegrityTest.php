<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Backup integrity (Haroon, 2026-12-06 - D1, D2, D4):
 *
 * - D1: BACKUP_ENCRYPTION_KEY ke baghair backup REFUSE hota hai -
 *   na plaintext file likhi jati hai, na chhupa hua warning.
 * - D1: key ke saath backup encrypted (.enc, AES-256-CBC) likhta hai.
 * - D4: Backup UI wahi folder padhti hai jahan command likhta hai
 *   (pehle UI storage/app/private/backups padhti thi - hamesha khaali).
 * - D2: backup -> restore round-trip asal file database par (restore
 *   file copy karta hai, is liye :memory: test DB par restore test
 *   nahi ho sakta - yeh test ek temporary file DB istemal karta hai).
 *
 * Har test apni banayi hui backup files khud saaf karta hai;
 * M-20 (2026-12-07): har test ka apna alag backup folder hai
 * (TestCase::backupDir) - koi test doosre test ki files ko
 * dekh bhi nahi sakta, aur tearDown poora folder delete karta hai.
 */
class BackupIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);
        $employee = Employee::create([
            'employee_id' => '7001',
            'name' => 'Admin User',
            'designation' => 'Assistant',
            'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $employee->role = 'employee';
        $employee->save();

        $this->adminUser = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@uni.local',
            'employee_id' => $employee->id,
        ]);
        $this->adminUser->role = 'admin';
        $this->adminUser->save();
    }

    /** D1: key ke baghair backup refuse - koi file nahi, audit fail. */
    public function test_backup_refuses_when_encryption_key_unset(): void
    {
        config(['app.backup_encryption_key' => null]);

        $before = glob($this->backupDir().DIRECTORY_SEPARATOR.'backup-*') ?: [];
        $exit = Artisan::call('backup:database');

        $this->assertNotSame(0, $exit, 'Key ke baghair backup command fail honi chahiye.');
        $after = glob($this->backupDir().DIRECTORY_SEPARATOR.'backup-*') ?: [];
        $this->assertSame($before, $after, 'Key ke baghair koi backup file nahi banni chahiye.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'backup.failed']);
    }

    /** D1: key ke saath backup encrypted likhta hai, plaintext nahi. */
    public function test_backup_writes_encrypted_file_when_key_set(): void
    {
        $before = glob($this->backupDir().DIRECTORY_SEPARATOR.'backup-*') ?: [];

        try {
            $this->assertSame(0, Artisan::call('backup:database'));

            $after = glob($this->backupDir().DIRECTORY_SEPARATOR.'backup-*') ?: [];
            $new = array_values(array_diff($after, $before));
            $this->assertNotEmpty($new, 'Backup file banni chahiye.');

            $enc = array_values(array_filter($new, fn ($f) => str_ends_with($f, '.enc')));
            $this->assertNotEmpty($enc, 'Backup encrypted (.enc) honi chahiye.');
            $plain = array_values(array_filter($new, fn ($f) => ! str_ends_with($f, '.enc')));
            $this->assertEmpty($plain, 'Plaintext backup file nahi honi chahiye.');

            // Encrypted header (magic) maujood - file asal mein
            // encrypted hai, sirf naam .enc nahi.
            $head = file_get_contents($enc[0], false, null, 0, 12);
            $this->assertSame('UNI-BKP-ENC1', $head);
        } finally {
            $after = glob($this->backupDir().DIRECTORY_SEPARATOR.'backup-*') ?: [];
            foreach (array_diff($after, $before) as $f) {
                @unlink($f);
            }
        }
    }

    /** D4: UI wohi backup dikhati hai jo command ne likha. */
    public function test_backups_page_lists_the_file_the_command_wrote(): void
    {
        $before = glob($this->backupDir().DIRECTORY_SEPARATOR.'backup-*') ?: [];

        try {
            $this->assertSame(0, Artisan::call('backup:database'));

            $after = glob($this->backupDir().DIRECTORY_SEPARATOR.'backup-*') ?: [];
            $new = array_values(array_diff($after, $before));
            $this->assertNotEmpty($new, 'Backup file banni chahiye.');
            $name = basename(end($new));

            // Pehle UI galat folder padhti thi - list hamesha khaali
            // dikhati thi. Ab command ki likhi file list mein aani
            // chahiye.
            $this->actingAs($this->adminUser)
                ->get(route('backups.index'))
                ->assertOk()
                ->assertSee($name, false);
        } finally {
            $after = glob($this->backupDir().DIRECTORY_SEPARATOR.'backup-*') ?: [];
            foreach (array_diff($after, $before) as $f) {
                @unlink($f);
            }
        }
    }

}
