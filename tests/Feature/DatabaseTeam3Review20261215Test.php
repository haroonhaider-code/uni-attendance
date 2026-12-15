<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Team 3 (Database/PostgreSQL) review 2026-12-15 ke regression
 * tests. Har test usi bug ko pakarta hai jo asal PostgreSQL 16
 * par measure karke mila tha - yeh tests SQLite par chalte hain
 * lekin wohi code path cover karte hain jo dono DB par chalta
 * hai (LOWER() wali query, expression unique index, FK indexes).
 * PostgreSQL-specific saboot (migration fail, rollback, EXPLAIN)
 * review report mein hai, yahan nahi - CI par PG hai hi nahi.
 */
class DatabaseTeam3Review20261215Test extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->admin = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@uni.local',
        ]);
        $this->admin->role = 'super_admin';
        $this->admin->save();
    }

    protected function makeEmployee(string $code, string $name, ?string $email = null): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'email' => $email,
            'is_active' => true,
        ]);
        $employee->role = 'employee';
        $employee->save();

        return $employee->fresh();
    }

    public function test_employee_search_is_case_insensitive(): void
    {
        // Bug: PostgreSQL ka LIKE case-sensitive hai, SQLite ka
        // nahi - server par "haroon" search karne se "Haroon
        // Haider" nahi milta tha. Fix: LOWER(column) LIKE
        // LOWER(?) dono DB par.
        $this->makeEmployee('7044', 'Haroon Haider');

        $this->actingAs($this->admin)
            ->get(route('employees.index', ['search' => 'haroon']))
            ->assertOk()
            ->assertSee('Haroon Haider');

        $this->actingAs($this->admin)
            ->get(route('employees.index', ['search' => 'HAROON']))
            ->assertOk()
            ->assertSee('Haroon Haider');
    }

    public function test_case_duplicate_employee_id_is_rejected_by_form(): void
    {
        // Bug: "E00001" ke hote hue "e00001" ban jata tha, phir
        // CSV/lookup ambiguous ho jata tha.
        $this->makeEmployee('E00001', 'First Person');

        $this->actingAs($this->admin)
            ->post(route('employees.store'), [
                'employee_id' => 'e00001',
                'name' => 'Second Person',
                'role' => 'employee',
            ])
            ->assertSessionHasErrors('employee_id');

        $this->assertSame(1, Employee::count());
    }

    public function test_case_duplicate_employee_email_is_rejected_by_form(): void
    {
        $this->makeEmployee('7001', 'First Person', 'person@uni.local');

        $this->actingAs($this->admin)
            ->post(route('employees.store'), [
                'employee_id' => '7002',
                'name' => 'Second Person',
                'email' => 'PERSON@uni.local',
                'role' => 'employee',
            ])
            ->assertSessionHasErrors('email');

        $this->assertSame(1, Employee::count());
    }

    public function test_case_duplicate_is_rejected_by_database_index(): void
    {
        // Form validation race mein bypass ho sakti hai - asal
        // backstop LOWER() expression unique index hai. Seedha DB
        // insert bhi fail hona chahiye.
        $this->makeEmployee('E00001', 'First Person');

        $this->expectException(QueryException::class);
        DB::table('employees')->insert([
            'employee_id' => 'e00001',
            'name' => 'Second Person',
            'role' => 'employee',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_case_duplicate_user_email_is_rejected_by_form(): void
    {
        // Login email bhi case-insensitive unique honi chahiye,
        // warna do login ek hi email ke case-variant ban jate hain.
        $this->actingAs($this->admin)
            ->post(route('users.store'), [
                'name' => 'Copy Cat',
                'email' => 'ADMIN@uni.local',
                'role' => 'employee',
                'password' => 'Team3TestPass123',
                'password_confirmation' => 'Team3TestPass123',
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_audit_log_date_filter_includes_whole_day_only(): void
    {
        // whereDate() ki jagah range wali query hai - din ki aakhri
        // second wali row aani chahiye, agle din ki pehli second
        // wali nahi.
        AuditLog::forceCreate([
            'user_id' => $this->admin->id,
            'action' => 'team3.late',
            'created_at' => '2026-11-05 23:59:59',
        ]);
        AuditLog::forceCreate([
            'user_id' => $this->admin->id,
            'action' => 'team3.nextday',
            'created_at' => '2026-11-06 00:00:00',
        ]);

        // Note: action ka naam filter dropdown mein bhi aata hai,
        // is liye assertDontSee yahan ghalat hoga - asal rows
        // view data ke logs se ginni hain.
        $response = $this->actingAs($this->admin)
            ->get(route('audit-logs.index', ['date' => '2026-11-05']))
            ->assertOk();
        $actions = $response->viewData('logs')->getCollection()->pluck('action')->all();
        $this->assertContains('team3.late', $actions);
        $this->assertNotContains('team3.nextday', $actions);
    }

    public function test_leave_date_filter_accepts_slash_format(): void
    {
        // 'date' validation rule 2026/11/05 qubool karta hai -
        // query se pehle Y-m-d normalize hota hai, warna
        // PostgreSQL plain DATE comparison par error deta.
        $employee = $this->makeEmployee('7001', 'Leave Person');
        Leave::forceCreate([
            'employee_id' => $employee->id,
            'type' => 'casual',
            'from_date' => '2026-11-04',
            'to_date' => '2026-11-06',
            'status' => 'approved',
            'half_day' => false,
        ]);

        $this->actingAs($this->admin)
            ->get(route('leaves.index', ['date' => '2026/11/05']))
            ->assertOk()
            ->assertSee('Leave Person');
    }

    public function test_foreign_key_columns_have_indexes(): void
    {
        // PostgreSQL par yeh indexes missing thay (SQLite par
        // thay) - migration 2026_12_15_000001 dono par yakeeni
        // banati hai. Yahan sirf chand ahem walay check hain,
        // poori list migration mein hai.
        $this->assertTrue(Schema::hasIndex('employees', 'employees_department_id_index'));
        $this->assertTrue(Schema::hasIndex('employees', 'employees_shift_id_index'));
        $this->assertTrue(Schema::hasIndex('employees', 'employees_alternate_shift_id_index'));
        $this->assertTrue(Schema::hasIndex('leaves', 'leaves_decided_by_index'));
        $this->assertTrue(Schema::hasIndex('overtime_approvals', 'overtime_approvals_employee_id_index'));
        $this->assertTrue(Schema::hasIndex('approval_requests', 'approval_requests_requester_id_index'));
    }

    public function test_case_insensitive_unique_indexes_exist(): void
    {
        $this->assertTrue(Schema::hasIndex('employees', 'employees_employee_id_lower_unique'));
        $this->assertTrue(Schema::hasIndex('employees', 'employees_email_lower_unique'));
        $this->assertTrue(Schema::hasIndex('users', 'users_email_lower_unique'));
    }
}
