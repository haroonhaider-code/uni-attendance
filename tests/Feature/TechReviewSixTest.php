<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tech review six (2026-12-08): "Not set" sweep.
 *
 * Rule: "Not set" sirf wahan rehta hai jahan data hona chahiye
 * tha aur nahi hai (employee ka naam, shift, device IP). Jahan
 * khaali hona normal hai, wahan "-" (optional note, koi model na
 * hona, console se aaya log) ya "Not yet" (punch time) aata hai.
 */
class TechReviewSixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::create(['name' => 'Computing Labs']);
        $shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);
        $adminEmployee = Employee::create([
            'employee_id' => '7001', 'name' => 'Admin User',
            'designation' => 'Assistant', 'department_id' => $dept->id,
            'shift_id' => $shift->id, 'campus' => 'CFD Campus', 'is_active' => true,
        ]);
        $adminEmployee->role = 'employee';
        $adminEmployee->save();

        $this->adminUser = User::factory()->create([
            'name' => 'Admin User', 'email' => 'admin@uni.local',
            'employee_id' => $adminEmployee->id,
        ]);
        $this->adminUser->role = 'super_admin';
        $this->adminUser->save();
    }

    protected User $adminUser;

    /**
     * Model-less log (jaise backup.downloaded) aur console se aaya
     * log: subject aur IP nahi hote - yeh normal hai, "Not set"
     * ghalat hai. Page par "Not set" kahin nahi aana chahiye.
     */
    public function test_audit_log_page_shows_dash_for_missing_subject_and_ip(): void
    {
        AuditLog::record('backup.downloaded', null, null, ['file' => 'backup-2026-12-08.zip']);

        $response = $this->actingAs($this->adminUser)->get(route('audit-logs.index'));

        $response->assertOk();
        $response->assertSeeText('backup.downloaded');
        $response->assertDontSeeText('Not set');
    }
}
