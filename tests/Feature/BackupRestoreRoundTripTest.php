<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * D2 (Haroon, 2026-12-06): backup -> restore round-trip.
 *
 * Backup ke baad ki tabdeeli restore ke baad gayab honi chahiye -
 * wahi proof ke restore asal mein chala, sirf request file nahi hui.
 *
 * Yeh class RefreshDatabase istemal NAHI karti - restore file copy
 * karta hai aur :memory: test DB ka koi file target nahi hota. Is
 * liye yeh test apni temporary FILE database par chalta hai (migrate
 * + apna data + backup + restore + assert + cleanup). RefreshDatabase
 * ke saath file DB par switch karne se uska transaction bookkeeping
 * toot jata hai (setPdo() transaction counter 0 kar deta hai, jabke
 * :memory: PDO par setUp wali transaction khuli rehti hai - agle
 * tests "cannot start a transaction within a transaction" se poison
 * ho jate hain). Alag class mein yeh masla hai hi nahi.
 */
class BackupRestoreRoundTripTest extends TestCase
{
    public function test_backup_then_restore_round_trip_on_file_database(): void
    {
        $before = glob($this->backupDir().DIRECTORY_SEPARATOR.'*') ?: [];
        $tmp = storage_path('app/test-restore-'.uniqid().'.sqlite');
        touch($tmp);

        try {
            // Is test ki default database yahi temporary file hai.
            config(['database.connections.sqlite.database' => $tmp]);
            Artisan::call('migrate', ['--force' => true]);

            $dept = Department::create(['name' => 'Computing Labs']);
            $shift = Shift::create([
                'name' => 'Faculty Shift',
                'start_time' => '09:00', 'late_time' => '10:00',
                'min_exit_time' => '14:00', 'end_time' => '17:00',
            ]);
            Employee::create([
                'employee_id' => '7002',
                'name' => 'Marker User',
                'designation' => 'Assistant',
                'department_id' => $dept->id,
                'shift_id' => $shift->id,
                'campus' => 'CFD Campus',
                'is_active' => true,
            ]);
            $this->assertDatabaseHas('employees', ['employee_id' => '7002']);

            $this->assertSame(0, Artisan::call('backup:database'));
            $enc = glob($this->backupDir().DIRECTORY_SEPARATOR.'backup-*.sqlite.enc') ?: [];
            $this->assertNotEmpty($enc, 'Encrypted backup file banni chahiye.');
            $backup = basename(end($enc));

            // Backup ke BAAD ki tabdeeli - restore ke baad gayab
            // honi chahiye.
            Employee::create([
                'employee_id' => '7009',
                'name' => 'After Backup User',
                'designation' => 'Assistant',
                'department_id' => $dept->id,
                'shift_id' => $shift->id,
                'campus' => 'CFD Campus',
                'is_active' => true,
            ]);
            $this->assertDatabaseHas('employees', ['employee_id' => '7009']);

            $this->assertSame(0, Artisan::call('backup:restore', ['file' => $backup, '--force' => true]));

            // Restore ne file badal di - purana PDO stale hai.
            // (Is class mein RefreshDatabase nahi hai, is liye purge
            // mehfooz hai.)
            DB::purge('sqlite');

            $this->assertDatabaseHas('employees', ['employee_id' => '7002']);
            $this->assertDatabaseMissing('employees', ['employee_id' => '7009']);
        } finally {
            @unlink($tmp);
            @unlink($tmp.'-wal');
            @unlink($tmp.'-shm');
            $after = glob($this->backupDir().DIRECTORY_SEPARATOR.'*') ?: [];
            foreach (array_diff($after, $before) as $f) {
                @unlink($f);
            }
        }
    }
}
