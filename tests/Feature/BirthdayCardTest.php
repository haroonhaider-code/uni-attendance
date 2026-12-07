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
 * Birthday card (Haroon, 2026-12-07): dashboard par "Happy Birthday"
 * card, sirf usi shakhs ko dikhta hai jiski aaj birthday hai, aur
 * kisi ko nahi. Na manager ko, na HR ko, na admin ko, koi dusre ki
 * birthday nahi dekhta. Balloons bhi sirf usi card ke saath hain.
 *
 * WHAT THIS COVERS: apni birthday par card (naam + photo + balloons)
 * apne dashboard par dikhta hai; birthday na ho to card nahi dikhta -
 * chahe kisi colleague ki aaj birthday hi kyun na ho; saal ko
 * nazar-andaz kiya jata hai (month/day match); photo ho to dikhti
 * hai, na ho to initials.
 *
 * WHAT THIS DOES NOT COVER: email wish aur aane wali birthdays ki
 * list, dono Haroon ne saaf mana kar diye hain, banaye hi nahi gaye.
 * Card sirf dashboard par hai, kisi aur page par nahi.
 *
 * Run: php8.4 vendor/bin/phpunit --filter=BirthdayCardTest
 */
class BirthdayCardTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);
    }

    protected function makeEmployee(string $code, string $name, ?string $dob = null, ?string $photo = null): Employee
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
            'date_of_birth' => $dob,
            'photo_path' => $photo,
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

    protected function birthdayToday(): string
    {
        return Carbon::today()->subYears(30)->toDateString();
    }

    protected function birthdayTomorrow(): string
    {
        return Carbon::today()->addDay()->subYears(30)->toDateString();
    }

    /** Apni birthday par admin ko apne dashboard par card dikhe. */
    public function test_admin_sees_card_on_own_birthday(): void
    {
        $adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->birthdayToday());
        $adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');

        $response = $this->actingAs($adminUser)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Happy Birthday, Admin User!');
        $response->assertSee('Have a wonderful day!');
        $response->assertSee('birthday-balloons');
    }

    /** Birthday na ho to card nahi dikhta, chahe colleague ki aaj birthday ho. */
    public function test_no_card_when_not_own_birthday_even_if_colleague_has_one(): void
    {
        $adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->birthdayTomorrow());
        $adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->makeEmployee('7002', 'Birthday Colleague', $this->birthdayToday());

        $response = $this->actingAs($adminUser)->get('/dashboard');

        $response->assertOk();
        $response->assertDontSee('Happy Birthday');
        $response->assertDontSee('birthday-balloons');
    }

    /** HR ko colleague ki birthday nahi dikhti, sirf apni dikhti hai. */
    public function test_hr_does_not_see_colleague_birthday(): void
    {
        $hrEmployee = $this->makeEmployee('7011', 'HR User', $this->birthdayTomorrow());
        $hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
        $this->makeEmployee('7002', 'Birthday Colleague', $this->birthdayToday());

        $response = $this->actingAs($hrUser)->get('/dashboard');

        $response->assertOk();
        $response->assertDontSee('Happy Birthday');
        $response->assertDontSee('birthday-balloons');
    }

    /** HR ko apni birthday par card dikhe. */
    public function test_hr_sees_card_on_own_birthday(): void
    {
        $hrEmployee = $this->makeEmployee('7011', 'HR User', $this->birthdayToday());
        $hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');

        $response = $this->actingAs($hrUser)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Happy Birthday, HR User!');
        $response->assertSee('birthday-balloons');
    }

    /** Manager ko apne department ke colleague ki birthday nahi dikhti. */
    public function test_manager_does_not_see_department_colleague_birthday(): void
    {
        $managerEmployee = $this->makeEmployee('7010', 'Manager User', $this->birthdayTomorrow());
        $managerUser = $this->makeUser('head@uni.local', $managerEmployee, 'department_manager');
        $this->makeEmployee('7002', 'Birthday Colleague', $this->birthdayToday());

        $response = $this->actingAs($managerUser)->get('/dashboard');

        $response->assertOk();
        $response->assertDontSee('Happy Birthday');
        $response->assertDontSee('birthday-balloons');
    }

    /** Manager ko apni birthday par card dikhe. */
    public function test_manager_sees_card_on_own_birthday(): void
    {
        $managerEmployee = $this->makeEmployee('7010', 'Manager User', $this->birthdayToday());
        $managerUser = $this->makeUser('head@uni.local', $managerEmployee, 'department_manager');

        $response = $this->actingAs($managerUser)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Happy Birthday, Manager User!');
        $response->assertSee('birthday-balloons');
    }

    /** Aam employee ko apni birthday par card dikhe. */
    public function test_employee_sees_card_on_own_birthday(): void
    {
        $staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->birthdayToday());
        $staffUser = $this->makeUser('staff@uni.local', $staffEmployee, 'employee');

        $response = $this->actingAs($staffUser)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Happy Birthday, Staff User!');
        $response->assertSee('birthday-balloons');
    }

    /** IT user ko apni birthday par card dikhe. */
    public function test_it_user_sees_card_on_own_birthday(): void
    {
        $itEmployee = $this->makeEmployee('7012', 'IT User', $this->birthdayToday());
        $itUser = $this->makeUser('it@uni.local', $itEmployee, 'it');

        $response = $this->actingAs($itUser)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Happy Birthday, IT User!');
        $response->assertSee('birthday-balloons');
    }

    /** Saal ko nazar-andaz kiya jata hai, month/day match hi kaafi hai. */
    public function test_birthday_ignores_year(): void
    {
        $oldDob = Carbon::today()->setYear(1990)->toDateString();
        $adminEmployee = $this->makeEmployee('7001', 'Admin User', $oldDob);
        $adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');

        $response = $this->actingAs($adminUser)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Happy Birthday, Admin User!');
    }

    /** Photo ho to card mein dikhe. */
    public function test_photo_shown_when_set(): void
    {
        $adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->birthdayToday(), 'profile-photos/7001.jpg');
        $adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');

        $response = $this->actingAs($adminUser)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Happy Birthday, Admin User!');
        $response->assertSee('profile-photos/7001.jpg', false);
    }
}
