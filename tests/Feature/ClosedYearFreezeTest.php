<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Closed-year freeze (Haroon ka faisla, 2026-12-05).
 *
 * Rollover ke baad band saal mein NAYI leave nahi file ho sakti
 * (validation error, khamoshi se skip nahi); khula saal waisa hi
 * chalta hai; rollover dobara chalana closure row duplicate nahi
 * karta; earned carry max 5 + casual lapse waisay hi rehtay hain.
 *
 * SCOPE: freeze sirf NAYI leave ko rokta hai — jo leave rollover
 * SE PEHLE file ho chuki thi, us ka approve hona ab bhi band
 * saal ke `used` mein likhta hai (neeche aakhri test).
 *
 * Run: php artisan test --filter=ClosedYearFreezeTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class ClosedYearFreezeTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Employee $adminEmployee;
    protected Employee $staffEmployee;
    protected User $adminUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'super_admin');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
    }

    protected function makeEmployee(string $code, string $name): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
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
        // Role is not mass-assignable — explicit assignment only.
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    /** Rollover se pehle koi saal band nahi hota. */
    public function test_no_year_is_closed_before_rollover(): void
    {
        $this->assertFalse(LeaveBalance::isYearClosed(2026));
        $this->assertFalse(LeaveBalance::isYearClosed(2027));

        // Khulay saal mein leave banti hai — guard kuch nahi rokta.
        $leave = Leave::create([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-08',
            'reason' => 'Test leave',
            'half_day' => false,
        ]);
        $this->assertTrue($leave->exists);
    }

    /** Band saal (2026) mein nayi leave validation error se rukti hai. */
    public function test_new_leave_in_closed_year_is_refused_with_validation_error(): void
    {
        LeaveBalance::rolloverYear(2026, 2027);

        $this->assertTrue(LeaveBalance::isYearClosed(2026));
        $this->assertDatabaseHas('leave_year_closures', ['year' => 2026]);

        try {
            Leave::create([
                'employee_id' => $this->staffEmployee->id,
                'type' => 'casual',
                'from_date' => '2026-12-07',
                'to_date' => '2026-12-08',
                'reason' => 'Test leave',
                'half_day' => false,
            ]);
            $this->fail('Band saal mein nayi leave banni hi nahi chahiye thi.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Year 2026 is closed', $e->getMessage());
        }

        $this->assertDatabaseCount('leaves', 0);
    }

    /** Dec->Jan leave bhi band hai — us ka December hissa band saal mein hai. */
    public function test_leave_spanning_closed_and_open_year_is_refused(): void
    {
        LeaveBalance::rolloverYear(2026, 2027);

        try {
            Leave::create([
                'employee_id' => $this->staffEmployee->id,
                'type' => 'casual',
                'from_date' => '2026-12-30',
                'to_date' => '2027-01-02',
                'reason' => 'Test leave',
                'half_day' => false,
            ]);
            $this->fail('Band saal ko chhoonay wali leave banni hi nahi chahiye thi.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Year 2026 is closed', $e->getMessage());
        }

        $this->assertDatabaseCount('leaves', 0);
    }

    /** Khulay saal (2027) mein leave rollover ke baad bhi banti hai. */
    public function test_new_leave_in_open_year_still_works_after_rollover(): void
    {
        LeaveBalance::rolloverYear(2026, 2027);

        $this->assertFalse(LeaveBalance::isYearClosed(2027));

        $leave = Leave::create([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2027-01-04',
            'to_date' => '2027-01-05',
            'reason' => 'Test leave',
            'half_day' => false,
        ]);

        $this->assertTrue($leave->exists);
        $this->assertDatabaseHas('leaves', [
            'employee_id' => $this->staffEmployee->id,
            'from_date' => '2027-01-04',
            'to_date' => '2027-01-05',
        ]);
    }

    /** Dobara rollover: closure row duplicate nahi hoti, carry stack nahi hota. */
    public function test_rollover_twice_does_not_duplicate_closure_row(): void
    {
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]); // 8 unused -> carry 5

        LeaveBalance::rolloverYear(2026, 2027);
        LeaveBalance::rolloverYear(2026, 2027);

        $this->assertDatabaseCount('leave_year_closures', 1);
        $this->assertTrue(LeaveBalance::isYearClosed(2026));
        // Carry sirf ek dafa: 2027 earned 10 (default) + 5 = 15, 20 nahi.
        $this->assertSame(15.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2027)->where('type', 'earned')->first()->entitled);
    }

    /** Freeze ke baad bhi: earned carry max 5, casual lapse. */
    public function test_earned_carry_max_five_and_casual_lapse_hold_after_freeze(): void
    {
        $casual = LeaveBalance::ensureFor($this->staffEmployee->id, 'casual', 2026);
        $casual->update(['entitled' => 15, 'used' => 5]); // 10 unused -> lapse
        $earned = LeaveBalance::ensureFor($this->staffEmployee->id, 'earned', 2026);
        $earned->update(['entitled' => 10, 'used' => 2]); // 8 unused -> carry 5

        LeaveBalance::rolloverYear(2026, 2027);

        $this->assertSame(15.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2027)->where('type', 'casual')->first()->entitled);
        $this->assertSame(15.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2027)->where('type', 'earned')->first()->entitled);
    }

    /**
     * SCOPE: rollover SE PEHLE file hui pending leave ka approve hona
     * freeze se NAHI rukta — woh nayi leave nahi, pehle se maujood
     * hai, aur us ke December din band saal ke `used` mein likhtay hain.
     */
    public function test_pending_leave_filed_before_closure_can_still_be_approved(): void
    {
        $leave = Leave::create([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-08',
            'reason' => 'Test leave',
            'half_day' => false,
        ]);

        LeaveBalance::rolloverYear(2026, 2027);
        $this->assertTrue(LeaveBalance::isYearClosed(2026));

        $response = $this->actingAs($this->adminUser)
            ->post(route('leaves.approve', $leave), ['decision_note' => 'Approved for test.']);

        $response->assertRedirect(route('leaves.index'));
        $this->assertSame('approved', $leave->fresh()->status);
        // 2026-12-07 (Mon) + 2026-12-08 (Tue) = 2 working days, band
        // saal ke `used` mein likhe gaye — freeze ne approve nahi roka.
        $this->assertSame(2.0, (float) LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->where('year', 2026)->where('type', 'casual')->first()->used);
    }
}
