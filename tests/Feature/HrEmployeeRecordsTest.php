<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Services\EmployeeCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * HR full responsibilities (Haroon, voice call 2026-12-07):
 * "HR ko uski saari responsibilities do" - HR adds, removes and
 * imports employee records, like an admin. "Super admin HR ki
 * rights add/remove kar sake" - the Role Rights page carries the
 * HR toggle (see RoleRightsTest for the toggle itself).
 *
 * What HR can NEVER do here (all asserted below): set anyone to
 * admin / super_admin / department_manager, change Role or
 * Status, or approve their own delete request - a delete still
 * needs a SECOND admin's approval (maker-checker). Since
 * 2026-12-08: HR cannot mint HR / IT records either - a record
 * HR creates or imports is always a plain Employee.
 *
 * Conventions copied from MakerCheckerTest / EmployeeCsvImportTest:
 * RefreshDatabase (phpunit.xml SQLite in-memory), actingAs() per
 * role, makeEmployee() / makeUser() helpers (role is NOT
 * mass-assignable - explicit assignment only).
 */
class HrEmployeeRecordsTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Shift $shift;
    protected Employee $adminEmployee;
    protected Employee $superAdminEmployee;
    protected Employee $hrEmployee;
    protected Employee $itEmployee;
    protected Employee $staffEmployee;
    protected User $adminUser;
    protected User $superAdminUser;
    protected User $hrUser;
    protected User $itUser;
    protected User $staffUser;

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

        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User');
        $this->hrEmployee = $this->makeEmployee('7005', 'HR User');
        $this->itEmployee = $this->makeEmployee('7006', 'IT User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $this->superAdminEmployee, 'super_admin');
        $this->hrUser = $this->makeUser('hr@uni.local', $this->hrEmployee, 'hr');
        $this->itUser = $this->makeUser('it@uni.local', $this->itEmployee, 'it');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
    }

    protected function makeEmployee(string $code, string $name): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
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

    /** A disposable employee with no history and no login - deletable. */
    protected function makeDisposableEmployee(): Employee
    {
        return $this->makeEmployee('7099', 'Disposable Employee');
    }

    /** Valid store payload for a new employee (role overridable). */
    protected function storePayload(string $code, string $name, array $overrides = []): array
    {
        return array_merge([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
            'department_id' => $this->deptLabs->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'role' => 'employee',
            'is_active' => '1',
            'joining_date' => '2026-01-05',
        ], $overrides);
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

    // -----------------------------------------------------------------
    // HR can add
    // -----------------------------------------------------------------

    public function test_hr_sees_add_import_and_delete_buttons(): void
    {
        $this->actingAs($this->hrUser)
            ->get(route('employees.index'))
            ->assertOk()
            ->assertSee('Add Employee')
            ->assertSee('Import CSV')
            ->assertSee('Edit')
            ->assertSee('Delete');
    }

    public function test_hr_can_add_employee(): void
    {
        $this->actingAs($this->hrUser)
            ->post(route('employees.store'), $this->storePayload('7101', 'New Hire'))
            ->assertRedirect(route('employees.index'));

        $this->assertDatabaseHas('employees', [
            'employee_id' => '7101', 'name' => 'New Hire',
            'role' => 'employee', 'is_active' => true,
        ]);
    }

    public function test_hr_created_employee_is_always_active(): void
    {
        $this->actingAs($this->hrUser)
            ->post(route('employees.store'), $this->storePayload('7101', 'New Hire', ['is_active' => '0']))
            ->assertRedirect(route('employees.index'));

        $this->assertDatabaseHas('employees', ['employee_id' => '7101', 'is_active' => true]);
    }

    public function test_hr_cannot_escalate_role_on_create(): void
    {
        foreach (['admin', 'super_admin', 'department_manager'] as $i => $role) {
            $code = '71'.(10 + $i).'1';
            $this->actingAs($this->hrUser)
                ->post(route('employees.store'), $this->storePayload($code, 'Escalation Try', ['role' => $role]))
                ->assertSessionHasErrors('role');
            $this->assertDatabaseMissing('employees', ['employee_id' => $code]);
        }
    }

    // HR cannot mint HR / IT records either (Haroon, 2026-12-08):
    // a record HR creates is always a plain Employee - only an
    // admin may create an HR or IT record. The Role select is
    // admin-only on the form, and store() forces it server-side,
    // so even a crafted request cannot set hr / it.
    public function test_hr_cannot_set_hr_or_it_role_on_create(): void
    {
        foreach (['hr', 'it'] as $i => $role) {
            $code = '72'.(10 + $i).'1';
            $this->actingAs($this->hrUser)
                ->post(route('employees.store'), $this->storePayload($code, 'Role Try', ['role' => $role]))
                ->assertRedirect(route('employees.index'));
            $this->assertDatabaseHas('employees', ['employee_id' => $code, 'role' => 'employee']);
        }
    }

    public function test_hr_create_form_hides_role_select(): void
    {
        $this->actingAs($this->hrUser)
            ->get(route('employees.create'))
            ->assertOk()
            ->assertDontSee('<select id="role"', false)
            ->assertSee('name="role" value="employee"', false);
    }

    public function test_admin_can_still_create_hr_employee(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('employees.store'), $this->storePayload('7201', 'New HR', ['role' => 'hr']))
            ->assertRedirect();

        $this->assertDatabaseHas('employees', ['employee_id' => '7201', 'role' => 'hr']);
    }

    // -----------------------------------------------------------------
    // HR can edit, but never Role or Status
    // -----------------------------------------------------------------

    public function test_hr_can_edit_employee_but_not_role_or_status(): void
    {
        $this->actingAs($this->hrUser)
            ->patch(route('employees.update', $this->staffEmployee), [
                'employee_id' => '7002',
                'name' => 'Renamed Staff',
                'designation' => 'Assistant',
                'department_id' => $this->deptLabs->id,
                'shift_id' => $this->shift->id,
                'role' => 'admin',
                'is_active' => '0',
            ])
            ->assertRedirect();

        $fresh = $this->staffEmployee->fresh();
        $this->assertSame('Renamed Staff', $fresh->name);
        $this->assertSame('employee', $fresh->role);
        $this->assertTrue((bool) $fresh->is_active);
    }

    // -----------------------------------------------------------------
    // HR can file a delete, but never approve it (maker-checker)
    // -----------------------------------------------------------------

    public function test_hr_can_file_delete_but_employee_stays_until_second_admin_approves(): void
    {
        $employee = $this->makeDisposableEmployee();

        $this->actingAs($this->hrUser)
            ->delete(route('employees.destroy', $employee))
            ->assertRedirect(route('employees.index'));

        $this->assertDatabaseHas('employees', ['id' => $employee->id]);
        $this->assertDatabaseHas('approval_requests', [
            'action' => 'employee.delete',
            'requester_id' => $this->hrUser->id,
            'status' => 'pending',
            'target_id' => $employee->id,
        ]);
    }

    public function test_hr_cannot_approve_their_own_delete_request(): void
    {
        $employee = $this->makeDisposableEmployee();

        $this->actingAs($this->hrUser)->delete(route('employees.destroy', $employee));
        $request = ApprovalRequest::query()->where('action', 'employee.delete')->firstOrFail();

        // Model level: HR is not an admin, so approveBy refuses.
        $this->assertNotNull($request->approveBy($this->hrUser));
        $this->assertSame('pending', $request->fresh()->status);

        // HTTP level: the approvals queue itself is admin-only.
        $this->actingAs($this->hrUser)->get(route('approvals.index'))->assertForbidden();
        $this->actingAs($this->hrUser)
            ->post(route('approvals.approve', $request))
            ->assertForbidden();
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertDatabaseHas('employees', ['id' => $employee->id]);

        // A second ADMIN approves - the delete lands.
        $this->actingAs($this->superAdminUser)
            ->post(route('approvals.approve', $request))
            ->assertRedirect(route('approvals.index'));

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertDatabaseMissing('employees', ['id' => $employee->id]);
    }

    // -----------------------------------------------------------------
    // HR can import, but never privileged roles or Status
    // -----------------------------------------------------------------

    public function test_hr_can_import_csv(): void
    {
        $csv = $this->csv([$this->validRow('7101', 'Imported One')]);

        $this->actingAs($this->hrUser)->get(route('employees.import'))->assertOk();
        $this->actingAs($this->hrUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
            ->assertOk();
        $this->actingAs($this->hrUser)
            ->post(route('employees.import.confirm'))
            ->assertRedirect(route('employees.index'));

        $this->assertDatabaseHas('employees', ['employee_id' => '7101', 'role' => 'employee']);
    }

    public function test_hr_imported_row_is_always_active(): void
    {
        $csv = $this->csv([$this->validRow('7101', 'Imported One', ['is_active' => 'no'])]);

        $this->actingAs($this->hrUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
            ->assertOk();
        $this->actingAs($this->hrUser)
            ->post(route('employees.import.confirm'))
            ->assertRedirect(route('employees.index'));

        $this->assertDatabaseHas('employees', ['employee_id' => '7101', 'is_active' => true]);
    }

    public function test_hr_cannot_import_privileged_roles(): void
    {
        $csv = $this->csv([
            $this->validRow('7101', 'Admin Try', ['role' => 'admin']),
            $this->validRow('7102', 'Head Try', ['role' => 'department_manager']),
        ]);

        // HR ki import mein role force hota hai (hrfix, 2026-12-08):
        // privileged role reject nahi hoti, plain employee ban jata
        // hai - HR kabhi privileged record nahi bana sakta.
        $this->actingAs($this->hrUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
            ->assertOk()
            ->assertDontSee('cannot be imported');
        $this->actingAs($this->hrUser)
            ->post(route('employees.import.confirm'))
            ->assertRedirect(route('employees.index'));

        $this->assertDatabaseHas('employees', ['employee_id' => '7101', 'role' => 'employee']);
        $this->assertDatabaseHas('employees', ['employee_id' => '7102', 'role' => 'employee']);
    }

    public function test_hr_cannot_change_role_via_csv_update(): void
    {
        $csv = $this->csv([array_merge($this->validRow('7002', 'Staff User'), ['role' => 'hr'])]);

        $this->actingAs($this->hrUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv), 'mode' => 'update'])
            ->assertOk()
            ->assertSee('Only an admin can change a role here');
        $this->actingAs($this->hrUser)
            ->post(route('employees.import.confirm'))
            ->assertRedirect(route('employees.index'));

        $this->assertSame('employee', $this->staffEmployee->fresh()->role);
    }

    // CSV add mode (Haroon, 2026-12-08): same force as the form -
    // a row HR imports is always a plain Employee, even when the
    // file says hr / it. Only an admin imports HR / IT rows.
    public function test_hr_csv_import_forces_employee_role(): void
    {
        $csv = $this->csv([
            $this->validRow('7101', 'HR Try', ['role' => 'hr']),
            $this->validRow('7102', 'IT Try', ['role' => 'it']),
        ]);

        $this->actingAs($this->hrUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
            ->assertOk();
        $this->actingAs($this->hrUser)
            ->post(route('employees.import.confirm'))
            ->assertRedirect(route('employees.index'));

        $this->assertDatabaseHas('employees', ['employee_id' => '7101', 'role' => 'employee']);
        $this->assertDatabaseHas('employees', ['employee_id' => '7102', 'role' => 'employee']);
    }

    // -----------------------------------------------------------------
    // IT and plain employee still cannot add / import
    // -----------------------------------------------------------------

    public function test_it_and_plain_employee_still_cannot_add_or_import(): void
    {
        foreach ([$this->itUser, $this->staffUser] as $user) {
            $this->actingAs($user)->get(route('employees.create'))->assertForbidden();
            $this->actingAs($user)
                ->post(route('employees.store'), $this->storePayload('7101', 'Nope'))
                ->assertForbidden();
            $this->actingAs($user)->get(route('employees.import'))->assertForbidden();
            $this->actingAs($user)->delete(route('employees.destroy', $this->staffEmployee))->assertForbidden();
        }

        $this->assertDatabaseMissing('employees', ['employee_id' => '7101']);
    }

    // -----------------------------------------------------------------
    // Super admin can set the HR role (Edit Employee + Users pages)
    // -----------------------------------------------------------------

    public function test_super_admin_sees_hr_option_on_employee_edit_and_can_set_hr(): void
    {
        $this->actingAs($this->superAdminUser)
            ->get(route('employees.edit', $this->staffEmployee))
            ->assertOk()
            ->assertSee('value="hr"', false);

        $this->actingAs($this->superAdminUser)
            ->patch(route('employees.update', $this->staffEmployee), [
                'employee_id' => '7002',
                'name' => 'Staff User',
                'designation' => 'Assistant',
                'department_id' => $this->deptLabs->id,
                'shift_id' => $this->shift->id,
                'role' => 'hr',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $this->assertSame('hr', $this->staffEmployee->fresh()->role);
        // The linked login follows the record - Gate role and HR
        // record never drift apart.
        $this->assertSame('hr', $this->staffUser->fresh()->role);
    }

    public function test_super_admin_sees_hr_option_on_user_edit_and_can_set_hr(): void
    {
        $this->actingAs($this->superAdminUser)
            ->get(route('users.edit', $this->staffUser))
            ->assertOk()
            ->assertSee('value="hr"', false);

        $this->actingAs($this->superAdminUser)
            ->patch(route('users.update', $this->staffUser), [
                'name' => 'Staff User',
                'email' => 'staff@uni.local',
                'employee_id' => $this->staffEmployee->id,
                'role' => 'hr',
            ])
            ->assertRedirect();

        $this->assertSame('hr', $this->staffUser->fresh()->role);
        $this->assertSame('hr', $this->staffEmployee->fresh()->role);
    }
}
