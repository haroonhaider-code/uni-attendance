<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Week Roster layout (Haroon, 2026-12-07): the week grid overflowed,
 * SUN cut off, horizontal scrollbar. The grid must fit a laptop
 * screen with no scrollbar: short times, tight cells.
 *
 * Ye sirf dikhawa check karta hai, shift ka waqt ya roster ka
 * hisaab nahi badalta.
 */
class WeekRosterLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptSecurity;
    protected Shift $nightShift;
    protected Shift $minuteShift;
    protected Employee $guardEmployee;
    protected Employee $headEmployee;
    protected User $headUser;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-07 10:00:00');

        $this->deptSecurity = Department::create(['name' => 'Security']);
        $this->nightShift = Shift::create([
            'name' => 'Security Night Shift',
            'start_time' => '20:00', 'late_time' => '20:30',
            'min_exit_time' => '00:00', 'end_time' => '04:00',
            'is_night_shift' => true,
        ]);
        $this->minuteShift = Shift::create([
            'name' => 'Half Hour Shift',
            'start_time' => '08:30', 'late_time' => '09:00',
            'min_exit_time' => '12:00', 'end_time' => '17:30',
        ]);

        $this->headEmployee = Employee::create([
            'employee_id' => '7010',
            'name' => 'Security Head',
            'designation' => 'Head',
            'department_id' => $this->deptSecurity->id,
            'shift_id' => $this->nightShift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $this->headEmployee->role = 'department_manager';
        $this->headEmployee->save();

        $this->guardEmployee = Employee::create([
            'employee_id' => '7019',
            'name' => 'Fazal Elahi Khalil',
            'designation' => 'Guard',
            'department_id' => $this->deptSecurity->id,
            'shift_id' => $this->nightShift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $this->guardEmployee->role = 'employee';
        $this->guardEmployee->save();

        $this->headUser = User::factory()->create([
            'name' => 'Security Head',
            'email' => 'sechead@uni.local',
            'employee_id' => $this->headEmployee->id,
        ]);
        $this->headUser->role = 'department_manager';
        $this->headUser->save();
    }

    public function test_night_shift_shows_short_time_without_minutes(): void
    {
        $response = $this->actingAs($this->headUser)
            ->get(route('security-roster.index'));

        $response->assertOk();
        $response->assertSee('8 PM - 4 AM');
        $response->assertDontSee('<p class="font-semibold text-slate-900 whitespace-nowrap">8:00 PM', false);
        $response->assertSee('Night');
    }

    public function test_shift_with_minutes_keeps_full_time(): void
    {
        $this->guardEmployee->shift_id = $this->minuteShift->id;
        $this->guardEmployee->save();

        $response = $this->actingAs($this->headUser)
            ->get(route('security-roster.index'));

        $response->assertOk();
        $response->assertSee('8:30 AM - 5:30 PM');
    }

    public function test_all_seven_day_columns_render(): void
    {
        $response = $this->actingAs($this->headUser)
            ->get(route('security-roster.index'));

        $response->assertOk();
        foreach (['07 Dec', '08 Dec', '09 Dec', '10 Dec', '11 Dec', '12 Dec', '13 Dec'] as $date) {
            $response->assertSee($date);
        }
        $response->assertSee('Fazal Elahi Khalil');
    }
}
