<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Off-days help text (Haroon, 2026-12-07): employees create/edit
 * par off-days wali madad (help) ka text bahut lamba tha —
 * "Applies only to weekly-pattern shifts — a rotating shift
 * ignores this override." Ab chhota text hai: "Default: shift's
 * off days. Custom: this employee's own off days. Weekly-pattern
 * shifts only." Select options aur pro-rata / auto check-out
 * wali lines bhi chhoti kar di gayi hain.
 *
 * WHAT THIS COVERS: create aur edit pages par naya chhota
 * off-days text dikhta hai, purana lamba text ("rotating shift
 * ignores this override") kahin nahi dikhta, aur naye option
 * labels ("Default (shift's off days)", "No weekly off
 * (7 days working)") dikhte hain.
 *
 * WHAT THIS DOES NOT COVER: off-days ka asal hisaab (konsi
 * shift par kaunse off days lagte hain — ShiftScheduleTest
 * mein hai), aur off-days save karna (EmployeeController
 * wale tests mein hai). Ye test sirf dikhne wala text
 * check karta hai.
 *
 * Run: php8.4 vendor/bin/phpunit --filter=OffDaysHelpTextTest
 */
class OffDaysHelpTextTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected User $adminUser;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->employee = $this->makeEmployee('7002', 'Test Employee');
    }

    protected function makeEmployee(string $code, string $name): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'email' => strtolower(str_replace(' ', '.', $name)).'@uni.local',
            'department_id' => $this->dept->id,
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

    /** Create page: naya chhota off-days text dikhe, purana lamba text na dikhe. */
    public function test_create_page_shows_short_off_days_text(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/employees/create');

        $response->assertOk();
        // assertSee(..., false): text mein apostrophe (') hai — escaped
        // needle (&#039;) static blade text se match nahi karta.
        $response->assertSee("Default: shift's off days. Custom: this employee's own off days. Weekly-pattern shifts only.", false);
        $response->assertSee("Default (shift's off days)", false);
        $response->assertSee('No weekly off (7 days working)', false);
        $response->assertSee('Sets the pro-rata leave entitlement for the joining year.', false);
        $response->assertSee('Checks this employee out automatically at shift end. Untick on event days so overtime is not lost.', false);
        $response->assertDontSee('rotating shift ignores this override');
        $response->assertDontSee('a rotating shift ignores');
    }

    /** Edit page: wahi naya chhota off-days text dikhe, purana lamba text na dikhe. */
    public function test_edit_page_shows_short_off_days_text(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/employees/'.$this->employee->id.'/edit');

        $response->assertOk();
        $response->assertSee("Default: shift's off days. Custom: this employee's own off days. Weekly-pattern shifts only.", false);
        $response->assertSee("Default (shift's off days)", false);
        $response->assertSee('No weekly off (7 days working)', false);
        $response->assertSee('Checks this employee out automatically at shift end. Untick on event days so overtime is not lost.', false);
        $response->assertDontSee('rotating shift ignores this override');
        $response->assertDontSee('a rotating shift ignores');
    }
}
