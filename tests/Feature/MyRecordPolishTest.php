<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * My Record polish bundle (Haroon, 2026-12-06, voice call 17:34 /
 * 17:35 / 17:42–17:43): look polish + record header removal + Role
 * box visibility - all in resources/views/employees/show.blade.php.
 *
 * - The record page shows NO big name/email display: the h2 is
 *   plain "Employee Record", the photo-panel name line and the
 *   Email tile are gone. Name/email live ONLY in the nav
 *   profile-picture dropdown (desktop trigger + dropdown content,
 *   mobile menu).
 * - The Role tile shows ONLY when the VIEWER is admin, super_admin,
 *   hr or it - an employee or Department Head never sees it, even
 *   on their OWN record.
 * - Everything else is unchanged: the other field tiles, photo,
 *   leave bars, buttons and behaviour are exactly as before.
 *
 * Note: the employee's name still appears in the page HTML as the
 * photo's alt text (accessibility) and in the nav (the logged-in
 * user's own name) - the tests below assert the VISIBLE displays
 * are gone, not the alt text.
 */
class MyRecordPolishTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Shift $shift;
    protected Employee $staffEmployee;
    protected Employee $managerEmployee;
    protected Employee $hrEmployee;
    protected Employee $itEmployee;
    protected Employee $adminEmployee;
    protected Employee $superAdminEmployee;
    protected User $staffUser;
    protected User $managerUser;
    protected User $hrUser;
    protected User $itUser;
    protected User $adminUser;
    protected User $superAdminUser;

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
        $this->managerEmployee = $this->makeEmployee('7004', 'Manager User', $this->deptIt);
        $this->hrEmployee = $this->makeEmployee('7005', 'HR User', $this->deptLabs);
        $this->itEmployee = $this->makeEmployee('7006', 'IT User', $this->deptLabs);
        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);
        $this->superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User', $this->deptLabs);

        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
        $this->managerUser = $this->makeUser('manager@uni.local', $this->managerEmployee, 'department_manager');
        $this->hrUser = $this->makeUser('hr@uni.local', $this->hrEmployee, 'hr');
        $this->itUser = $this->makeUser('it@uni.local', $this->itEmployee, 'it');
        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $this->superAdminEmployee, 'super_admin');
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
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    public function test_record_page_has_no_name_in_the_heading(): void
    {
        $response = $this->actingAs($this->staffUser)->get(route('my-record'));
        $response->assertOk();
        // UX review should-fix 12 (2026-12-12): page ka title ab
        // h1 hai, h2 NAHI - har page par ek h1 hona chahiye.
        // Heading ka text wahi hai, sirf tag badla hai.
        $response->assertSee('Employee Record</h1>', false);
        $response->assertDontSee('Employee Record -');
        // The old photo-panel name line is gone too.
        $response->assertDontSee('mt-3 text-lg font-semibold leading-tight text-slate-900">Staff User</p>', false);
    }

    public function test_record_page_has_no_email_tile(): void
    {
        $response = $this->actingAs($this->staffUser)->get(route('my-record'));
        $response->assertOk();
        $response->assertDontSee('Email</dt>', false);
    }

    public function test_record_page_still_shows_the_other_information_tiles(): void
    {
        $response = $this->actingAs($this->staffUser)->get(route('my-record'));
        $response->assertOk();
        foreach (['Employee ID', 'Date of Joining', 'Shift', 'Auto check-out', 'Campus', 'Specialization', 'Date of Birth', 'Category'] as $label) {
            $response->assertSee($label);
        }
        $response->assertSee('7002');
        $response->assertSee('Information');
        $response->assertSee('Leave Balance');
    }

    public function test_role_box_visible_matrix(): void
    {
        // "Another record" means a record the viewer is ALLOWED to
        // open - access itself is unchanged by this change: IT can
        // only ever open their OWN record (authorizeEmployeeAccess
        // has no IT branch), and a Department Head only their own
        // department's records. The Role rule is on the viewer, so
        // each leg below asserts what that viewer sees where they
        // are allowed to look.
        $itColleague = $this->makeEmployee('7012', 'IT Colleague', $this->deptIt);

        $visibleOwnAndOther = [
            $this->adminUser,
            $this->superAdminUser,
            $this->hrUser,
        ];
        foreach ($visibleOwnAndOther as $viewer) {
            // Own record…
            $this->actingAs($viewer)->get(route('my-record'))
                ->assertOk()
                ->assertSee('Role</dt>', false);
            // …and another employee's record.
            $this->actingAs($viewer)->get(route('employees.show', $this->staffEmployee))
                ->assertOk()
                ->assertSee('Role</dt>', false);
        }

        // IT: own record only (another employee's record is a 403
        // for IT - existing access rule, not this change).
        $this->actingAs($this->itUser)->get(route('my-record'))
            ->assertOk()
            ->assertSee('Role</dt>', false);
        $this->actingAs($this->itUser)->get(route('employees.show', $this->itEmployee))
            ->assertOk()
            ->assertSee('Role</dt>', false);
        $this->actingAs($this->itUser)->get(route('employees.show', $this->staffEmployee))
            ->assertForbidden();

        // Employee: own record, both routes - never the Role box.
        $this->actingAs($this->staffUser)->get(route('my-record'))
            ->assertOk()
            ->assertDontSee('Role</dt>', false);
        $this->actingAs($this->staffUser)->get(route('employees.show', $this->staffEmployee))
            ->assertOk()
            ->assertDontSee('Role</dt>', false);

        // Department Head: own record + a record from their OWN
        // department - never the Role box.
        $this->actingAs($this->managerUser)->get(route('my-record'))
            ->assertOk()
            ->assertDontSee('Role</dt>', false);
        $this->actingAs($this->managerUser)->get(route('employees.show', $itColleague))
            ->assertOk()
            ->assertDontSee('Role</dt>', false);
    }

    public function test_nav_dropdown_shows_the_logged_in_users_name_and_email(): void
    {
        // Desktop dropdown content (rendered in the page HTML) and
        // the mobile menu both carry name + email.
        $response = $this->actingAs($this->staffUser)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('Staff User');
        $response->assertSee('staff@uni.local');
    }

    public function test_record_page_uses_a_mobile_first_grid(): void
    {
        // 390px guard (regression): the info grid starts at one
        // column and only widens at sm/lg - nothing on this page
        // uses a fixed width that could overflow a phone. The live
        // 390px screenshot check still belongs to Haroon's pull.
        $response = $this->actingAs($this->staffUser)->get(route('my-record'));
        $response->assertOk();
        $response->assertSee('grid flex-1 grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3', false);
        $response->assertDontSee('min-w-[', false);
    }
}
