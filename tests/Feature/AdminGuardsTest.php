<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Services\EmployeeCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Admin guards (review 2026-12-07: M-1 UserController::update, M-2
 * CSV import roles).
 *
 * What these tests prove: an admin login cannot be linked to an
 * employee through the edit form (M-1), and a CSV file cannot create
 * admin / super_admin employee records or a Department Head unless
 * the importer is a super_admin (M-2).
 *
 * What they do NOT prove: the same rules on the create form (M-1)
 * and the employee form (M-2) - those already had the checks and
 * are covered by StandaloneAdminTest and EmployeeCsvImportTest.
 * Haroon's own login (employee 7044, already a linked super_admin)
 * is the one exception to M-1 and must keep its link.
 */
class AdminGuardsTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Shift $shift;
    protected Employee $haroon;
    protected Employee $staff;
    protected Employee $adminEmployee;
    protected User $haroonUser;
    protected User $adminUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        // Haroon's own record - the ONE linked super_admin.
        $this->haroon = $this->makeEmployee('7044', 'Haroon Haider', 'haroon.haider@nu.edu.pk');
        $this->haroon->role = 'super_admin';
        $this->haroon->save();

        $this->staff = $this->makeEmployee('7002', 'Staff User', 'staff@uni.local');
        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User', 'admin@uni.local');

        $this->haroonUser = $this->makeUser('haroon.haider@nu.edu.pk', $this->haroon, 'super_admin');
        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'admin');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staff, 'employee');
    }

    protected function makeEmployee(string $code, string $name, string $email): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'email' => $email,
            'department_id' => $this->deptLabs->id,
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

    protected function updatePayload(User $target, string $role, ?int $employeeId): array
    {
        return [
            'name' => $target->name,
            'email' => $target->email,
            'role' => $role,
            'employee_id' => $employeeId,
        ];
    }

    /** M-1: a super_admin editing an admin login cannot link it to an employee. */
    public function test_super_admin_cannot_link_admin_login_to_employee_on_update(): void
    {
        $this->actingAs($this->haroonUser)
            ->put(route('users.update', $this->adminUser), $this->updatePayload($this->adminUser, 'admin', $this->staff->id))
            ->assertSessionHasErrors('employee_id');

        $this->assertSame($this->adminEmployee->id, (int) $this->adminUser->fresh()->employee_id);
    }

    /** M-1: promoting a linked employee login to admin is refused the same way. */
    public function test_promoting_linked_employee_login_to_admin_is_refused(): void
    {
        $this->actingAs($this->haroonUser)
            ->put(route('users.update', $this->staffUser), $this->updatePayload($this->staffUser, 'admin', $this->staff->id))
            ->assertSessionHasErrors('employee_id');

        $this->assertSame('employee', $this->staffUser->fresh()->role);
    }

    /** M-1 exception: Haroon's own login keeps its existing link on edit. */
    public function test_haroons_own_login_keeps_its_link_on_update(): void
    {
        $this->actingAs($this->haroonUser)
            ->put(route('users.update', $this->haroonUser), $this->updatePayload($this->haroonUser, 'super_admin', $this->haroon->id))
            ->assertRedirect(route('users.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame($this->haroon->id, (int) $this->haroonUser->fresh()->employee_id);
    }

    /** M-2 (service): admin / super_admin roles are never importable. */
    public function test_csv_admin_and_super_admin_roles_are_rejected(): void
    {
        $parsed = EmployeeCsvService::parse($this->csv([
            $this->validRow('7101', 'Sneaky Admin', ['role' => 'admin']),
            $this->validRow('7102', 'Sneaky Super', ['role' => 'super_admin']),
            $this->validRow('7103', 'Plain Employee'),
        ]));

        $result = EmployeeCsvService::validateRows($parsed['rows']);

        $this->assertCount(1, $result['valid']);
        $this->assertCount(2, $result['invalid']);
        $this->assertSame([2, 3], array_map(fn ($r) => (int) $r['line'], $result['invalid']));
        foreach ($result['invalid'] as $row) {
            $this->assertStringContainsString('cannot be imported', implode(' ', $row['errors']));
        }
    }

    /** M-2 (service): department_manager needs the super_admin flag. */
    public function test_csv_department_manager_needs_super_admin_flag(): void
    {
        $parsed = EmployeeCsvService::parse($this->csv([
            $this->validRow('7101', 'New Head', ['role' => 'department_manager']),
        ]));

        $asAdmin = EmployeeCsvService::validateRows($parsed['rows']);
        $this->assertCount(0, $asAdmin['valid']);
        $this->assertCount(1, $asAdmin['invalid']);
        $this->assertStringContainsString('super_admin', implode(' ', $asAdmin['invalid'][0]['errors']));

        $asSuperAdmin = EmployeeCsvService::validateRows($parsed['rows'], true);
        $this->assertCount(1, $asSuperAdmin['valid']);
        $this->assertCount(0, $asSuperAdmin['invalid']);
    }

    /** M-2 (HTTP): an admin-role row is rejected in preview and never imported. */
    public function test_csv_admin_role_row_is_rejected_in_preview_and_never_imported(): void
    {
        $csv = $this->csv([
            $this->validRow('7101', 'Sneaky Admin', ['role' => 'admin']),
        ]);

        $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
            ->assertOk()
            ->assertViewHas('validCount', 0);

        $this->actingAs($this->adminUser)
            ->post(route('employees.import.confirm'))
            ->assertRedirect(route('employees.index'));

        $this->assertDatabaseMissing('employees', ['employee_id' => '7101']);
    }

    /** M-2 (HTTP): a department_manager row is valid only for a super_admin importer. */
    public function test_csv_department_manager_row_valid_only_for_super_admin(): void
    {
        $csv = $this->csv([
            $this->validRow('7101', 'New Head', ['role' => 'department_manager']),
        ]);

        $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
            ->assertOk()
            ->assertViewHas('validCount', 0);

        $this->actingAs($this->haroonUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
            ->assertOk()
            ->assertViewHas('validCount', 1);
    }
}
