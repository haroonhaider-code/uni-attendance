<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\Shift;
use App\Models\User;
use App\Services\BulkPhotoService;
use App\Services\EmployeeCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Bulk update via CSV (Haroon, 2026-12-07, "haan, bana do"): safe
 * mode, Add mode se alag. Rows employee_id se match hoti hain, sirf
 * maujood employees update hote hain, unknown IDs skip hote hain aur
 * kabhi create nahi hote. Blank field purani value rehne deta hai,
 * kabhi clear nahi karta. Leave balances ko haath nahi lagta. Role
 * rules (M-2) wahi hain jo Add mode mein hain. Preview mein har
 * employee ke liye old value se new value dikhta hai, confirm se
 * pehle.
 */
class EmployeeCsvBulkUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptIt;
    protected Shift $shift;
    protected Employee $staffEmployee;
    protected Employee $adminEmployee;
    protected Employee $superAdminEmployee;
    protected User $adminUser;
    protected User $superAdminUser;
    protected User $staffUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->deptIt = Department::create(['name' => 'IT Services']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User', $this->deptLabs, 'staff@uni.local');
        $this->adminEmployee = $this->makeEmployee('7001', 'Admin User', $this->deptLabs);
        $this->adminEmployee->role = 'admin';
        $this->adminEmployee->save();
        $this->superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User', $this->deptLabs);
        $this->superAdminEmployee->role = 'super_admin';
        $this->superAdminEmployee->save();

        $this->adminUser = $this->makeUser('admin@uni.local', $this->adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $this->superAdminEmployee, 'super_admin');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');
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

    protected function upload(string $csv): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('employees.csv', $csv);
    }

    protected function previewUpdate(User $user, string $csv)
    {
        return $this->actingAs($user)
            ->post(route('employees.import.preview'), [
                'file' => $this->upload($csv),
                'mode' => 'update',
            ]);
    }

    public function test_preview_shows_old_to_new_changes(): void
    {
        $csv = $this->csv([[
            'employee_id' => '7002',
            'designation' => 'Senior Assistant',
        ]]);

        $response = $this->previewUpdate($this->adminUser, $csv);
        $response->assertOk()
            ->assertViewHas('mode', 'update')
            ->assertViewHas('validCount', 1)
            ->assertSee('Will be updated')
            ->assertSee('Senior Assistant');

        $updates = $response->viewData('updates');
        $this->assertCount(1, $updates);
        $this->assertSame('7002', $updates[0]['employee']->employee_id);
        $this->assertSame([[
            'field' => 'Designation',
            'old' => 'Assistant',
            'new' => 'Senior Assistant',
        ]], $updates[0]['changes']);
    }

    public function test_update_applies_only_to_existing_and_skips_unknown(): void
    {
        $csv = $this->csv([
            ['employee_id' => '7002', 'designation' => 'Senior Assistant'],
            ['employee_id' => '9999', 'designation' => 'Ghost Person'],
        ]);

        $this->previewUpdate($this->adminUser, $csv)->assertOk()->assertViewHas('validCount', 1);

        $response = $this->actingAs($this->adminUser)
            ->post(route('employees.import.confirm'));
        $response->assertRedirect(route('employees.index'));

        $this->assertSame('Senior Assistant', Employee::where('employee_id', '7002')->firstOrFail()->designation);
        $this->assertDatabaseMissing('employees', ['employee_id' => '9999']);
        $response->assertSessionHas('import_skipped', [
            ['employee_id' => '9999', 'name' => '', 'reason' => 'Unknown employee ID'],
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'employees.bulk_updated']);
    }

    public function test_blank_fields_keep_old_values(): void
    {
        $csv = $this->csv([[
            'employee_id' => '7002',
            'designation' => 'Senior Assistant',
        ]]);

        $this->previewUpdate($this->adminUser, $csv)->assertOk();
        $this->actingAs($this->adminUser)->post(route('employees.import.confirm'))->assertRedirect();

        $employee = Employee::where('employee_id', '7002')->firstOrFail();
        $this->assertSame('Senior Assistant', $employee->designation);
        // Blank fields ne kuch clear nahi kiya.
        $this->assertSame('Staff User', $employee->name);
        $this->assertSame('staff@uni.local', $employee->email);
        $this->assertSame($this->deptLabs->id, $employee->department_id);
        $this->assertSame($this->shift->id, $employee->shift_id);
    }

    public function test_balances_untouched_by_update(): void
    {
        foreach (array_keys(LeaveBalance::DEFAULT_ENTITLEMENT) as $type) {
            LeaveBalance::ensureFor((int) $this->staffEmployee->id, $type, null, $this->staffEmployee->fresh());
        }
        $before = LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->orderBy('type')->get(['type', 'entitled', 'taken', 'carried'])->toArray();

        $csv = $this->csv([[
            'employee_id' => '7002',
            'designation' => 'Senior Assistant',
        ]]);
        $this->previewUpdate($this->adminUser, $csv)->assertOk();
        $this->actingAs($this->adminUser)->post(route('employees.import.confirm'))->assertRedirect();

        $after = LeaveBalance::where('employee_id', $this->staffEmployee->id)
            ->orderBy('type')->get(['type', 'entitled', 'taken', 'carried'])->toArray();
        $this->assertSame($before, $after);
    }

    public function test_role_change_rules_respected(): void
    {
        // Admin department_manager nahi bana sakta (M-2), sirf super_admin.
        $csv = $this->csv([[
            'employee_id' => '7002',
            'role' => 'department_manager',
        ]]);
        $response = $this->previewUpdate($this->adminUser, $csv);
        $response->assertOk()->assertViewHas('validCount', 0);
        $this->assertCount(1, $response->viewData('invalid'));

        // Super_admin bana sakta hai, aur linked login bhi sync hota hai.
        $response = $this->previewUpdate($this->superAdminUser, $csv);
        $response->assertOk()->assertViewHas('validCount', 1);
        $this->actingAs($this->superAdminUser)->post(route('employees.import.confirm'))->assertRedirect();
        $this->assertSame('department_manager', Employee::where('employee_id', '7002')->firstOrFail()->role);
        $this->assertSame(
            'department_manager',
            User::where('email', 'staff@uni.local')->firstOrFail()->role
        );
    }

    public function test_admin_and_super_admin_roles_never_valid_in_update(): void
    {
        foreach (['admin', 'super_admin'] as $role) {
            $csv = $this->csv([['employee_id' => '7002', 'role' => $role]]);
            $response = $this->previewUpdate($this->superAdminUser, $csv);
            $response->assertOk()->assertViewHas('validCount', 0);
            $this->assertCount(1, $response->viewData('invalid'));
        }
        $this->assertSame('employee', Employee::where('employee_id', '7002')->firstOrFail()->role);
    }

    public function test_last_admin_and_last_super_admin_cannot_be_demoted(): void
    {
        // SetUp mein 2 admins hain (plain admin + super_admin), is
        // liye pehle ek ko seedha model se hatao, taake sirf 1 bache.
        // Phir CSV se aakhri admin hatana mana hai (controller jaisa).
        // Actor standalone super_admin hai (kisi employee se linked
        // nahi), taake self-demotion rule beech mein na aaye.
        $actor = User::factory()->create([
            'name' => 'Standalone Actor',
            'email' => 'actor@uni.local',
            'employee_id' => null,
        ]);
        $actor->role = 'super_admin';
        $actor->save();

        $this->superAdminEmployee->role = 'employee';
        $this->superAdminEmployee->save();
        $this->superAdminUser->role = 'employee';
        $this->superAdminUser->save();

        $csv = $this->csv([['employee_id' => '7001', 'role' => 'employee']]);
        $response = $this->previewUpdate($actor, $csv);
        $response->assertOk()->assertViewHas('validCount', 0);
        $invalid = $response->viewData('invalid');
        $this->assertStringContainsString('last admin', $invalid[0]['errors'][0]);

        // Doosri taraf: sirf super_admin bache to woh bhi nahi hat sakta.
        $this->adminEmployee->role = 'employee';
        $this->adminEmployee->save();
        $this->adminUser->role = 'employee';
        $this->adminUser->save();
        $this->superAdminEmployee->role = 'super_admin';
        $this->superAdminEmployee->save();
        $this->superAdminUser->role = 'super_admin';
        $this->superAdminUser->save();

        $csv = $this->csv([['employee_id' => '7007', 'role' => 'employee']]);
        $response = $this->previewUpdate($actor, $csv);
        $response->assertOk()->assertViewHas('validCount', 0);
        $invalid = $response->viewData('invalid');
        $this->assertStringContainsString('last super_admin', $invalid[0]['errors'][0]);
    }

    public function test_demoting_one_admin_while_super_admin_remains_is_allowed(): void
    {
        // Super_admin bhi admin gina jata hai (controller jaisa), is
        // liye plain admin hatane par bhi 1 admin baaki rehta hai.
        $csv = $this->csv([['employee_id' => '7001', 'role' => 'employee']]);
        $response = $this->previewUpdate($this->superAdminUser, $csv);
        $response->assertOk()->assertViewHas('validCount', 1);
        $this->actingAs($this->superAdminUser)->post(route('employees.import.confirm'))->assertRedirect();
        $this->assertSame('employee', Employee::where('employee_id', '7001')->firstOrFail()->role);
    }

    public function test_self_demotion_is_refused(): void
    {
        // Admin apni record khud demote nahi kar sakta (controller jaisa).
        // Team 2 (2026-12-15): ab pehle hierarchy guard rokta hai -
        // plain admin CSV se admin record chhoo hi nahi sakta, apni
        // bhi nahi. Rok pehle se sakht hai, sirf message badla hai.
        $csv = $this->csv([['employee_id' => '7001', 'role' => 'employee']]);
        $response = $this->previewUpdate($this->adminUser, $csv);
        $response->assertOk()->assertViewHas('validCount', 0);
        $invalid = $response->viewData('invalid');
        $this->assertStringContainsString('Only a super_admin', $invalid[0]['errors'][0]);
    }

    public function test_no_change_row_is_skipped(): void
    {
        $csv = $this->csv([[
            'employee_id' => '7002',
            'name' => 'Staff User',
            'email' => 'staff@uni.local',
            'designation' => 'Assistant',
            'department' => 'Computing Labs',
            'shift' => 'Faculty Shift',
            'role' => 'employee',
            'campus' => 'CFD Campus',
            'is_active' => 'yes',
        ]]);

        $response = $this->previewUpdate($this->adminUser, $csv);
        $response->assertOk()->assertViewHas('validCount', 0);
        $skipped = $response->viewData('skipped');
        $this->assertCount(1, $skipped);
        $this->assertSame('No changes', $skipped[0]['reason']);
    }

    public function test_is_active_change_is_refused(): void
    {
        $csv = $this->csv([[
            'employee_id' => '7002',
            'is_active' => 'no',
        ]]);

        $response = $this->previewUpdate($this->adminUser, $csv);
        $response->assertOk()->assertViewHas('validCount', 0);
        $invalid = $response->viewData('invalid');
        $this->assertStringContainsString('is_active cannot be changed here', $invalid[0]['errors'][0]);
    }

    public function test_update_attaches_staged_photo(): void
    {
        // Photo stage karo jab employee nahi hai, phir employee seedha
        // banao (controller ke baghair, is liye photo attach nahi hui).
        $jpeg1x1 = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AvwH/2Q==');
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.photos'), ['photos' => [
                UploadedFile::fake()->createWithContent('7999.jpg', $jpeg1x1),
            ]]);
        $this->assertNotNull(BulkPhotoService::stagedPath('7999'));

        $employee = Employee::create([
            'employee_id' => '7999',
            'name' => 'Seeded Person',
            'designation' => 'Assistant',
            'department_id' => $this->deptLabs->id,
            'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $employee->role = 'employee';
        $employee->save();

        $csv = $this->csv([[
            'employee_id' => '7999',
            'designation' => 'Senior Assistant',
        ]]);
        $this->previewUpdate($this->adminUser, $csv)->assertOk()->assertViewHas('validCount', 1);
        $this->actingAs($this->adminUser)->post(route('employees.import.confirm'))->assertRedirect();

        $this->assertNotNull(Employee::where('employee_id', '7999')->firstOrFail()->photo_path);
        $this->assertNull(BulkPhotoService::stagedPath('7999'));
    }

    public function test_preview_without_mode_stays_add_mode(): void
    {
        $csv = $this->csv([[
            'employee_id' => '7101',
            'name' => 'New One',
        ]]);

        $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
            ->assertOk()
            ->assertViewHas('mode', 'add')
            ->assertViewHas('validCount', 1);
    }
}
