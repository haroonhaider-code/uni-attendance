<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Models\UserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Security gates (Haroon, 2026-12-06 — research doc High items):
 *
 * - C1 view-payroll: gate pehle har active login (IT ke ilawa) ko
 *   pass karta tha — ab tang hai: Admin/HR poora, manager sirf
 *   jab woh kisi department ka Head ho, employee sirf jab uska
 *   record ho (link ya email-match). IT bahar.
 * - C2 Daily Report: pehle toggle milte hi poori company nazar
 *   aati thi — ab Admin/HR sab, Head apna department, baaki sirf
 *   apni row.
 * - D3 backup files: poora DB dump download aur restore ki
 *   darkhwast sirf Admin/super_admin — IT nahi (list + run ab
 *   bhi IT ke liye khula hai, manage-backups par).
 *
 * Run: php artisan test --filter=SecurityGatesTest
 * (Uses the phpunit.xml SQLite in-memory database; never run
 * against the live database.)
 */
class SecurityGatesTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Shift $shift;
    protected Employee $staffEmployee;
    protected Employee $otherEmployee;
    protected Employee $managerEmployee;
    protected Employee $adminEmployee;
    protected User $adminUser;
    protected User $staffUser;
    protected User $managerUser;
    protected User $itUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->deptIt = Department::create(['name' => 'IT Services']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs);
        $this->otherEmployee = $this->makeEmployee('7003', 'Other User', $this->deptIt);
        $this->managerEmployee = $this->makeEmployee('7004', 'Manager User', $this->deptIt);
        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);

        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'super_admin');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
        $this->managerUser = $this->makeUser('manager@uni.local', $this->managerEmployee, 'department_manager');
        $this->itUser = $this->makeUser('it@uni.local', $this->otherEmployee, 'it');
    }

    protected function makeEmployee(string $code, string $name, Department $dept): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'department_id' => $dept->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $employee->role = 'employee';
        $employee->save();

        return $employee->fresh();
    }

    protected function makeUser(string $email, Employee $employee, string $role): User
    {
        $user = User::factory()->create([
            'name' => $employee->name,
            'email' => $email,
            'employee_id' => $employee->id,
        ]);
        // Role is not mass-assignable — explicit assignment only.
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    /** C1: jis login ka koi employee record hi nahi, woh payroll nahi dekh sakta. */
    public function test_unlinked_employee_cannot_open_monthly_payroll(): void
    {
        $ghost = User::factory()->create(['email' => 'ghost@uni.local', 'employee_id' => null]);
        $ghost->role = 'employee';
        $ghost->save();

        $this->actingAs($ghost->fresh())
            ->get(route('reports.monthly', ['month' => '2026-12']))
            ->assertForbidden();
    }

    /** C1: linked employee ko monthly par sirf apni row dikhti hai. */
    public function test_linked_employee_sees_only_own_row_on_monthly(): void
    {
        $response = $this->actingAs($this->staffUser)
            ->get(route('reports.monthly', ['month' => '2026-12']));

        $response->assertOk();
        $response->assertSeeText('Staff User');
        $response->assertDontSeeText('Other User');
        $response->assertDontSeeText('Manager User');
    }

    /** C1: department manager jiska koi department hi nahi, woh payroll CSV nahi khol sakta. */
    public function test_manager_without_department_cannot_open_payroll_csv(): void
    {
        $lonely = User::factory()->create(['email' => 'lonely@uni.local', 'employee_id' => null]);
        $lonely->role = 'department_manager';
        $lonely->save();

        $this->actingAs($lonely->fresh())
            ->get(route('reports.payroll.csv', ['month' => '2026-12']))
            ->assertForbidden();
    }

    /** C2: toggle mila hua plain employee Daily par sirf apni row dekhta hai. */
    public function test_employee_with_reports_toggle_sees_only_own_row_on_daily(): void
    {
        UserPermission::setGrants((int) $this->staffUser->id, 'employee', ['view-reports' => true]);

        $response = $this->actingAs($this->staffUser)->get(route('reports.daily'));

        $response->assertOk();
        $response->assertSeeText('Staff User');
        $response->assertDontSeeText('Other User');
        $response->assertDontSeeText('Manager User');
    }

    /** C2: toggle mila hua Head Daily par sirf apna department dekhta hai. */
    public function test_head_with_reports_toggle_sees_only_own_department_on_daily(): void
    {
        UserPermission::setGrants((int) $this->managerUser->id, 'department_manager', ['view-reports' => true]);

        $response = $this->actingAs($this->managerUser)->get(route('reports.daily'));

        $response->assertOk();
        $response->assertSeeText('Other User');
        $response->assertSeeText('Manager User');
        $response->assertDontSeeText('Staff User');
    }

    /** C2: Admin ko Daily par sab nazar aate hain. */
    public function test_admin_sees_all_on_daily(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('reports.daily'));

        $response->assertOk();
        $response->assertSeeText('Staff User');
        $response->assertSeeText('Other User');
        $response->assertSeeText('Manager User');
    }

    /** D3: IT poora database dump download nahi kar sakta. */
    public function test_it_cannot_download_backup(): void
    {
        Storage::disk('local')->put('backups/test-backup.sql', 'dummy-backup');

        try {
            $this->actingAs($this->itUser)
                ->get(route('backups.download', 'test-backup.sql'))
                ->assertForbidden();
        } finally {
            Storage::disk('local')->delete('backups/test-backup.sql');
        }
    }

    /** D3: Admin poora database dump download kar sakta hai. */
    public function test_admin_can_download_backup(): void
    {
        Storage::disk('local')->put('backups/test-backup.sql', 'dummy-backup');

        try {
            $response = $this->actingAs($this->adminUser)
                ->get(route('backups.download', 'test-backup.sql'));

            $response->assertOk();
            $this->assertSame('dummy-backup', $response->streamedContent());
        } finally {
            Storage::disk('local')->delete('backups/test-backup.sql');
        }
    }

    /** D3: IT restore ki darkhwast bhi nahi bhej sakta. */
    public function test_it_cannot_request_restore(): void
    {
        Storage::disk('local')->put('backups/test-backup.sql', 'dummy-backup');

        try {
            $this->actingAs($this->itUser)
                ->withSession(['auth.password_confirmed_at' => time()])
                ->post(route('backups.restore', 'test-backup.sql'))
                ->assertForbidden();
        } finally {
            Storage::disk('local')->delete('backups/test-backup.sql');
        }
    }

    /** D3: Admin ki restore darkhwast approvals queue mein jati hai (maker-checker). */
    public function test_admin_restore_request_goes_to_approvals(): void
    {
        Storage::disk('local')->put('backups/test-backup.sql', 'dummy-backup');

        try {
            $this->actingAs($this->adminUser)
                ->withSession(['auth.password_confirmed_at' => time()])
                ->post(route('backups.restore', 'test-backup.sql'))
                ->assertRedirect(route('approvals.index'));

            $this->assertDatabaseHas('approval_requests', [
                'action' => 'backup.restore',
                'requester_id' => $this->adminUser->id,
            ]);
        } finally {
            Storage::disk('local')->delete('backups/test-backup.sql');
            ApprovalRequest::where('action', 'backup.restore')->delete();
        }
    }
}
