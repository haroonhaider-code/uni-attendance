<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Services\EmployeeCsvService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Security audit Q2 (Group C, 2026-12-08) - replay / duplicate.
 *
 * - CSV import confirm: token loop se PEHLE consume hota hai, poora
 *   loop ek transaction mein hai, aur create par 23xxx (unique
 *   index) row ko duplicate ki tarah skip karta hai, 500 nahi.
 *   Single-threaded SQLite test mein asli concurrent race na mumkin
 *   hai (ApprovalAtomicityTest wali hi note), is liye sequential
 *   double-submit + preview-ke-baabaad-banne-wali row se prove hota
 *   hai: token ek dafa consume hone ke baad doosri confirm ko
 *   "No import is waiting" milta hai aur koi duplicate nahi banta.
 * - ApprovalRequest::rejectBy: approveBy jaisa shape (transaction
 *   + lock + andar re-check) - doosra reject 'already decided'.
 * - App layout mein global disable-on-submit snippet hai.
 *
 * Run: php8.4 vendor/bin/phpunit --filter=SecurityGroupCReplayTest
 */
class SecurityGroupCReplayTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Shift $shift;
    protected User $adminUser;
    protected User $superAdminUser;
    protected User $secondAdminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $superAdminEmployee = $this->makeEmployee('7007', 'Super Admin User');
        $secondAdminEmployee = $this->makeEmployee('7008', 'Second Admin User');

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->superAdminUser = $this->makeUser('superadmin@uni.local', $superAdminEmployee, 'super_admin');
        $this->secondAdminUser = $this->makeUser('admin2@uni.local', $secondAdminEmployee, 'admin');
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

    /** Doosri confirm "No import is waiting" deti hai, duplicate nahi banta. */
    public function test_sequential_double_confirm_is_refused_and_imports_once(): void
    {
        $csv = $this->csv([$this->validRow('7101', 'New One')]);

        $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
            ->assertOk();

        $this->actingAs($this->adminUser)
            ->post(route('employees.import.confirm'))
            ->assertRedirect(route('employees.index'));

        $this->assertSame(1, Employee::where('employee_id', '7101')->count());

        $second = $this->actingAs($this->adminUser)
            ->post(route('employees.import.confirm'));
        $second->assertRedirect(route('employees.import'));
        $second->assertSessionHasErrors('file');

        $this->assertSame(1, Employee::where('employee_id', '7101')->count());
        $this->assertSame(1, AuditLog::where('action', 'employees.imported')->count());
    }

    /** Preview ke baad banne wali row confirm par skip hoti hai, 500 nahi. */
    public function test_row_created_between_preview_and_confirm_is_skipped_not_500(): void
    {
        $csv = $this->csv([
            $this->validRow('7101', 'New One'),
            $this->validRow('7102', 'New Two'),
        ]);

        $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), ['file' => $this->upload($csv)])
            ->assertOk()
            ->assertViewHas('validCount', 2);

        // Doosri taraf se yeh row beech mein ban gayi (race ka
        // sequential roop): confirm dobara validate karta hai.
        $this->makeEmployee('7101', 'Already There');

        $this->actingAs($this->adminUser)
            ->post(route('employees.import.confirm'))
            ->assertRedirect(route('employees.index'));

        $this->assertSame('Already There', Employee::where('employee_id', '7101')->firstOrFail()->name);
        $this->assertDatabaseHas('employees', ['employee_id' => '7102', 'name' => 'New Two']);
        $this->assertSame(1, Employee::where('employee_id', '7101')->count());
    }

    /** Doosra reject 'already decided' deta hai, ek hi audit row banti hai. */
    public function test_double_reject_is_refused_and_audited_once(): void
    {
        $employee = $this->makeEmployee('7099', 'Disposable Employee');

        $request = ApprovalRequest::request(
            'employee.delete',
            $this->adminUser,
            'Delete employee '.$employee->name.' ('.$employee->employee_id.')',
            ['employee_id' => (int) $employee->id],
            Employee::class,
            (int) $employee->id
        );

        $this->assertNull($request->rejectBy($this->superAdminUser, 'Not needed.'));
        $this->assertSame('rejected', $request->fresh()->status);

        $error = $request->rejectBy($this->secondAdminUser, 'Again.');
        $this->assertSame('This request was already decided.', $error);

        $this->assertSame(1, AuditLog::where('action', 'approval.rejected')->count());
        // Reject kuch execute NAHI karta - target zinda rehta hai.
        $this->assertDatabaseHas('employees', ['employee_id' => '7099']);
    }

    /**
     * Global disable-on-submit ab app.js mein hai, layout ke inline
     * script mein NAHI (UX review must-fix 1, 2026-12-12): inline
     * script confirm wale handler se pehle chalti thi, is liye
     * confirm cancel karne par button hamesha ke liye band reh
     * jata tha. Hifazat wahi hai, sirf jagah badli hai - pehle
     * confirm, phir saare submit buttons band.
     */
    public function test_app_layout_has_global_disable_on_submit(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee("document.addEventListener('submit'", false);

        $js = file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString("document.addEventListener('submit'", $js);
        $this->assertStringContainsString('button.disabled = true', $js);
    }
}
