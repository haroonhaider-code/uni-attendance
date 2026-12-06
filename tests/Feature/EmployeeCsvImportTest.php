<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\Shift;
use App\Models\User;
use App\Services\EmployeeCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * CSV employee import / export (Haroon, 2026-12-06 — company
 * onboarding must-have).
 *
 * Template columns (13): employee_id, name, email, designation,
 * department, shift, role, joining_date, date_of_birth, category,
 * campus, specialization, is_active. Departments / shifts match by
 * NAME. Duplicates skip, never overwrite. Import creates EMPLOYEE
 * records only (never Users/passwords) + default leave balances
 * via LeaveBalance::ensureFor().
 */
class EmployeeCsvImportTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Shift $shift;
    protected Shift $altShift;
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
        $this->altShift = Shift::create([
            'name' => 'Evening Shift',
            'start_time' => '14:00', 'late_time' => '15:00',
            'min_exit_time' => '18:00', 'end_time' => '22:00',
        ]);

        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs, 'staff@uni.local');
        $this->managerEmployee = $this->makeEmployee('7004', 'Manager User', $this->deptIt);
        $this->managerEmployee->role = 'department_manager';
        $this->managerEmployee->save();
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

    protected function makeEmployee(string $code, string $name, Department $dept, ?string $email = null): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'email' => $email,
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

    /** Build a CSV string from rows (associative, column => value). */
    protected function csv(array $rows): string
    {
        $lines = [implode(',', EmployeeCsvService::COLUMNS)];
        foreach ($rows as $row) {
            $values = [];
            foreach (EmployeeCsvService::COLUMNS as $column) {
                $value = (string) ($row[$column] ?? '');
                $values[] = str_contains($value, ',') ? '"'.str_replace('"', '""', $value).'"' : $value;
            }
            $lines[] = implode(',', $values);
        }

        return implode("\n", $lines)."\n";
    }

    protected function validRow(string $code, string $name, array $overrides = []): array
    {
        return array_merge([
            'employee_id' => $code,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@uni.local',
            'designation' => 'Assistant',
            'department' => 'Computing Labs',
            'shift' => 'Faculty Shift',
            'role' => 'employee',
            'joining_date' => '2026-01-05',
            'date_of_birth' => '1995-03-10',
            'category' => 'Staff',
            'campus' => 'CFD Campus',
            'specialization' => '',
            'is_active' => 'yes',
        ], $overrides);
    }

    protected function upload(string $csv): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('employees.csv', $csv);
    }

    public function test_template_download_returns_the_exact_header(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('employees.import.template'));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertSame(
            implode(',', EmployeeCsvService::COLUMNS)."\n",
            $response->streamedContent()
        );
    }

    public function test_import_happy_path_creates_employees_and_balances(): void
    {
        $csv = $this->csv([
            $this->validRow('7101', 'New One'),
            $this->validRow('7102', 'New Two', ['department' => 'IT Services']),
        ]);
        $usersBefore = User::count();

        $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
            ->assertOk()
            ->assertViewHas('validCount', 2)
            ->assertViewHas('invalid', [])
            ->assertViewHas('skipped', []);

        $this->actingAs($this->adminUser)
            ->post(route('employees.import.confirm'))
            ->assertRedirect(route('employees.index'));

        $this->assertDatabaseHas('employees', ['employee_id' => '7101', 'name' => 'New One']);
        $this->assertDatabaseHas('employees', ['employee_id' => '7102', 'name' => 'New Two']);
        // Default leave balances for the current year (15/10/10).
        $one = Employee::where('employee_id', '7101')->firstOrFail();
        $this->assertSame(3, LeaveBalance::where('employee_id', $one->id)->count());
        $this->assertSame(15.0, (float) LeaveBalance::where('employee_id', $one->id)->where('type', 'casual')->firstOrFail()->entitled);
        // No login accounts were created by the import.
        $this->assertSame($usersBefore, User::count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'employees.imported']);
    }

    public function test_invalid_rows_are_reported_and_not_imported(): void
    {
        $csv = $this->csv([
            $this->validRow('7101', 'Good One'),
            $this->validRow('7102', 'Bad Email', ['email' => 'not-an-email']),
            $this->validRow('7103', 'No Such Dept', ['department' => 'Moon Base']),
            $this->validRow('7104', 'Bad Role', ['role' => 'boss']),
            ['employee_id' => '7105', 'name' => '', 'email' => ''],
        ]);

        $response = $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)]);
        $response->assertOk()->assertViewHas('validCount', 1);
        $invalid = $response->viewData('invalid');
        $this->assertCount(4, $invalid);
        $this->assertSame([3, 4, 5, 6], array_map(fn ($r) => (int) $r['line'], $invalid));

        $this->actingAs($this->adminUser)->post(route('employees.import.confirm'))->assertRedirect();

        $this->assertDatabaseHas('employees', ['employee_id' => '7101']);
        foreach (['7102', '7103', '7104', '7105'] as $code) {
            $this->assertDatabaseMissing('employees', ['employee_id' => $code]);
        }
    }

    public function test_duplicates_are_skipped_and_never_overwritten(): void
    {
        $csv = $this->csv([
            $this->validRow('7002', 'Hacker Name', ['email' => 'new@uni.local']),
            $this->validRow('7101', 'Email Clash', ['email' => 'staff@uni.local']),
            $this->validRow('7101', 'Same File Twice'),
            $this->validRow('7102', 'Actually New'),
        ]);

        // Row 2 was skipped, so 7101 is still free — row 3 is valid.
        $response = $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)]);
        $response->assertOk()->assertViewHas('validCount', 2);
        $this->assertCount(2, $response->viewData('skipped'));

        $this->actingAs($this->adminUser)->post(route('employees.import.confirm'))->assertRedirect();

        // The existing record is untouched…
        $this->assertSame('Staff User', Employee::where('employee_id', '7002')->firstOrFail()->name);
        $this->assertDatabaseMissing('employees', ['email' => 'staff@uni.local', 'employee_id' => '7101', 'name' => 'Email Clash']);
        // …and the two genuinely new rows landed.
        $this->assertDatabaseHas('employees', ['employee_id' => '7101', 'name' => 'Same File Twice']);
        $this->assertDatabaseHas('employees', ['employee_id' => '7102', 'name' => 'Actually New']);
    }

    public function test_wrong_header_is_refused(): void
    {
        $csv = "id,name\n7002,Someone\n";

        $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
            ->assertSessionHasErrors('file');
    }

    public function test_import_is_forbidden_for_hr_it_and_employee(): void
    {
        $csv = $this->csv([$this->validRow('7101', 'New One')]);

        foreach ([$this->hrUser, $this->itUser, $this->staffUser] as $user) {
            $this->actingAs($user)->get(route('employees.import'))->assertForbidden();
            $this->actingAs($user)
                ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
                ->assertForbidden();
            $this->actingAs($user)->post(route('employees.import.confirm'))->assertForbidden();
        }

        $this->assertDatabaseMissing('employees', ['employee_id' => '7101']);
    }

    public function test_export_scoping_head_sees_only_own_department(): void
    {
        // Head of IT Services: only IT rows, never Labs rows.
        $content = $this->actingAs($this->managerUser)->get(route('employees.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Manager User', $content);
        $this->assertStringNotContainsString('Staff User', $content);
        $this->assertStringNotContainsString('HR User', $content);

        // HR sees every department.
        $content = $this->actingAs($this->hrUser)->get(route('employees.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Staff User', $content);
        $this->assertStringContainsString('Manager User', $content);

        // Employee role: 403.
        $this->actingAs($this->staffUser)->get(route('employees.export'))->assertForbidden();

        $this->assertDatabaseHas('audit_logs', ['action' => 'employees.exported']);
    }

    public function test_export_escapes_formula_cells(): void
    {
        $tricky = $this->makeEmployee('7090', '=2+5', $this->deptLabs);
        $tricky->designation = '+cmd';
        $tricky->save();

        $content = $this->actingAs($this->adminUser)->get(route('employees.export'))->assertOk()->streamedContent();

        // The raw CSV must never start a cell with = or +.
        $this->assertStringContainsString("'=2+5", $content);
        $this->assertStringContainsString("'+cmd", $content);
        $this->assertStringNotContainsString("\n=2+5", $content);
    }

    public function test_export_round_trips_back_through_import(): void
    {
        $content = $this->actingAs($this->adminUser)->get(route('employees.export'))->assertOk()->streamedContent();

        // Exported then re-imported: every row is a duplicate, so
        // nothing new is created and nothing is overwritten.
        $response = $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($content)]);
        $response->assertOk()->assertViewHas('validCount', 0);
        $this->assertSame(Employee::count(), count($response->viewData('skipped')));
    }

    public function test_import_buttons_show_only_to_the_roles_that_may_use_them(): void
    {
        $this->actingAs($this->adminUser)->get(route('employees.index'))
            ->assertOk()
            ->assertSee('Import CSV')
            ->assertSee('Export CSV');

        $this->actingAs($this->managerUser)->get(route('employees.index'))
            ->assertOk()
            ->assertSee('Export CSV')
            ->assertDontSee('Import CSV');

        // A plain employee cannot open the directory at all
        // (no view-department-employees by default), so they never
        // see either button.
        $this->actingAs($this->staffUser)->get(route('employees.index'))->assertForbidden();
    }
}
