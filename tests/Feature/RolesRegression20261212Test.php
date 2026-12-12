<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Team 3 roles testing (2026-12-12) mein mile do bug:
 *
 * 1) Plain admin kisi admin / super_admin login ko DELETE kar sakta
 *    tha - hatta ke Haroon ke linked super_admin login ko bhi -
 *    jabke update() mein saaf rule hai ke plain admin admin/super
 *    login ko chhoo hi nahi sakta, sirf super_admin edit kar sakta
 *    hai. Delete edit se zyada khatarnak hai, is liye wahi rule
 *    destroy() par bhi lagna chahiye. Super_admin admin ko delete
 *    kar sakta hai (hierarchy), apna login koi nahi, last
 *    admin/super_admin wale purane guard waisay hi rehte hain.
 *
 * 2) GET /shifts/{id} (shifts.show) admin/super_admin ke liye 500
 *    deta tha - blade mein packed @elseOff@endif ki wajah se
 *    syntax error. Baaki roles ko gate par 403 milta tha, is liye
 *    page sirf unhi ke liye toota tha jin ke liye bana tha.
 */
class RolesRegression20261212Test extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected User $superUser;
    protected User $adminUser;
    protected User $haroonUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Day Shift', 'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        // Haroon ka linked super_admin - woh ek exception jo hamesha
        // mehfooz rehna chahiye.
        $haroon = Employee::create([
            'employee_id' => '7044', 'name' => 'Haroon Haider', 'designation' => 'Assistant, Computing Labs',
            'email' => 'haroon@uni.local', 'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id, 'campus' => 'CFD Campus', 'is_active' => true,
        ]);
        $haroon->role = 'super_admin';
        $haroon->save();

        $this->haroonUser = $this->makeUser('haroon@uni.local', 'super_admin', $haroon->id);
        $this->superUser = $this->makeUser('super@uni.local', 'super_admin');
        $this->adminUser = $this->makeUser('admin@uni.local', 'admin');
    }

    protected function makeUser(string $email, string $role, ?int $employeeId = null): User
    {
        $user = User::factory()->create(['name' => $email, 'email' => $email, 'employee_id' => $employeeId]);
        // Role mass-assignable nahi hai - explicit assignment hi chalegi.
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    public function test_plain_admin_cannot_delete_super_admin_login(): void
    {
        $this->actingAs($this->adminUser)
            ->delete(route('users.destroy', $this->superUser))
            ->assertSessionHasErrors('user');

        $this->assertNotNull(User::find($this->superUser->id));
    }

    public function test_plain_admin_cannot_delete_haroon_linked_super_login(): void
    {
        $this->actingAs($this->adminUser)
            ->delete(route('users.destroy', $this->haroonUser))
            ->assertSessionHasErrors('user');

        $this->assertNotNull(User::find($this->haroonUser->id));
    }

    public function test_plain_admin_cannot_delete_other_admin_login(): void
    {
        $otherAdmin = $this->makeUser('admin2@uni.local', 'admin');

        $this->actingAs($this->adminUser)
            ->delete(route('users.destroy', $otherAdmin))
            ->assertSessionHasErrors('user');

        $this->assertNotNull(User::find($otherAdmin->id));
    }

    public function test_super_admin_can_still_delete_plain_admin(): void
    {
        // Hierarchy ulta nahi hona chahiye: super_admin admin ko
        // delete kar sakta hai, warna galat admin login kabhi
        // hataya hi na ja sake.
        $this->actingAs($this->superUser)
            ->delete(route('users.destroy', $this->adminUser))
            ->assertRedirect();

        $this->assertNull(User::find($this->adminUser->id));
    }

    public function test_plain_admin_can_still_delete_plain_employee_login(): void
    {
        // Aam employee login delete karna admin ka roz ka kaam hai -
        // naya guard sirf admin/super_admin target par lagega.
        $staff = $this->makeUser('staff@uni.local', 'employee');

        $this->actingAs($this->adminUser)
            ->delete(route('users.destroy', $staff))
            ->assertRedirect();

        $this->assertNull(User::find($staff->id));
    }

    public function test_shifts_show_page_renders_for_admin_and_super(): void
    {
        foreach ([$this->adminUser, $this->superUser, $this->haroonUser] as $user) {
            $this->actingAs($user)
                ->get(route('shifts.show', $this->shift))
                ->assertOk()
                ->assertSee('Day Shift');
        }
    }
}
