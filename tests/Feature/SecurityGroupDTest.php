<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Shift;
use App\Models\User;
use App\Services\EmployeeCsvService;
use App\Services\ProfilePhotoService;
use App\Support\CsvSanitizer;
use App\Support\LikeSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Security audit Group D (Q7 + Q8 + Q9, audit 2026-12-08).
 *
 * Q7: LIKE wildcard escape (5 search sites) + ek hi CSV sanitizer.
 * Q8: profile photos private disk par, public disk par nahi.
 * Q9: dashboard N+1 (holidays ek dafa), streamed employee CSV
 * export, pgsql connect timeout, device_ingestion_logs index.
 */
class SecurityGroupDTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected User $adminUser;
    protected User $itUser;
    protected User $hrUser;
    protected User $managerUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $itEmployee = $this->makeEmployee('7002', 'IT User');
        $this->itUser = $this->makeUser('it@uni.local', $itEmployee, 'it');
        $hrEmployee = $this->makeEmployee('7003', 'HR User');
        $this->hrUser = $this->makeUser('hr@uni.local', $hrEmployee, 'hr');
        $managerEmployee = $this->makeEmployee('7004', 'Head User');
        $this->managerUser = $this->makeUser('head@uni.local', $managerEmployee, 'department_manager');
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
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    /** Asli 1x1 JPEG, bytes se bana hua (GD ke baghair). */
    protected function fakePhoto(): UploadedFile
    {
        $jpeg1x1 = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AvwH/2Q==');

        return UploadedFile::fake()->createWithContent('photo.jpg', $jpeg1x1);
    }

    // Q7: LIKE escape helper.

    public function test_like_search_escapes_percent_underscore_and_backslash(): void
    {
        $this->assertSame('a\\%b\\_c\\\\d', LikeSearch::escape('a%b_c\\d'));
        $this->assertSame('%100\\%%', LikeSearch::pattern('100%'));
        $this->assertSame('plain', LikeSearch::escape('plain'));
    }

    public function test_employee_search_percent_matches_only_literal_percent(): void
    {
        $percent = $this->makeEmployee('7101', 'A%B');
        $other = $this->makeEmployee('7102', 'AXB');

        $ids = $this->actingAs($this->adminUser)
            ->get(route('employees.index', ['search' => '%']))
            ->assertOk()
            ->viewData('employees')
            ->pluck('id')
            ->all();

        $this->assertContains($percent->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_employee_search_underscore_matches_only_literal_underscore(): void
    {
        $under = $this->makeEmployee('7103', 'A_B');
        $other = $this->makeEmployee('7104', 'AXB');

        $ids = $this->actingAs($this->adminUser)
            ->get(route('employees.index', ['search' => 'A_B']))
            ->assertOk()
            ->viewData('employees')
            ->pluck('id')
            ->all();

        $this->assertContains($under->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_user_search_percent_matches_only_literal_percent(): void
    {
        $percentEmployee = $this->makeEmployee('7105', 'P%User');
        $percentUser = $this->makeUser('p.user@uni.local', $percentEmployee, 'employee');
        $otherEmployee = $this->makeEmployee('7106', 'PXUser');
        $otherUser = $this->makeUser('px.user@uni.local', $otherEmployee, 'employee');

        $ids = $this->actingAs($this->adminUser)
            ->get(route('users.index', ['search' => '%']))
            ->assertOk()
            ->viewData('users')
            ->pluck('id')
            ->all();

        $this->assertContains($percentUser->id, $ids);
        $this->assertNotContains($otherUser->id, $ids);
    }

    // Q7: ek hi CSV sanitizer.

    public function test_employee_export_sanitizes_carriage_return_formula(): void
    {
        $employee = $this->makeEmployee('7107', "\r=2+5");
        $rows = EmployeeCsvService::exportRows(collect([$employee]));

        // Header ke baad wali row, name wala cell.
        $this->assertSame("'\r=2+5", $rows[1][1]);
    }

    public function test_employee_to_csv_sanitizes_any_caller_row(): void
    {
        $csv = EmployeeCsvService::toCsv([['employee_id', 'name'], ['7108', '=2+5']]);

        $this->assertStringContainsString("'=2+5", $csv);
        // Doosri dafa sanitize karne se dohra quote nahi lagta.
        $this->assertStringNotContainsString("''=2+5", $csv);
    }

    public function test_csv_sanitizer_covers_all_three_exports(): void
    {
        $this->assertSame("'\t=2+5", CsvSanitizer::sanitize("\t=2+5"));
        $this->assertSame('plain', CsvSanitizer::sanitize('plain'));
        $this->assertFalse(method_exists(EmployeeCsvService::class, 'escapeFormula'));
    }

    // Q8: photos private disk par.

    public function test_profile_photo_stored_on_private_disk_only(): void
    {
        $employee = $this->makeEmployee('7109', 'Photo User');

        $path = ProfilePhotoService::store($this->fakePhoto(), 'employee', (int) $employee->id);

        $this->assertNotNull($path);
        $this->assertStringStartsWith('profile-photos/', $path);
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_no_storage_link_is_configured(): void
    {
        $this->assertEmpty(config('filesystems.links'));
    }

    public function test_profile_photo_route_denies_guest_and_serves_owner(): void
    {
        $employee = $this->makeEmployee('7110', 'Photo Owner');
        $path = ProfilePhotoService::store($this->fakePhoto(), 'employee', (int) $employee->id);
        $employee->photo_path = $path;
        $employee->save();

        $url = route('profile-photos.show', ['path' => $path]);

        $this->get($url)->assertRedirect(route('login'));

        $owner = $this->makeUser('owner@uni.local', $employee, 'employee');
        $this->actingAs($owner)->get($url)->assertOk();

        $this->actingAs($this->adminUser)->get($url)->assertOk();
    }

    // Q9: dashboard N+1 - holidays ek dafa.

    public function test_dashboard_holiday_queries_do_not_grow_with_staff(): void
    {
        Holiday::create(['date' => Carbon::today()->toDateString(), 'name' => 'Test Holiday']);
        $this->makeEmployee('7111', 'Staff One');
        $this->makeEmployee('7112', 'Staff Two');

        // Ek hi listener, dono load ke beech count reset - agar
        // holidays har employee par query hoti to dusri load ka
        // count pehli se zyada hota.
        $count = 0;
        DB::listen(function ($query) use (&$count) {
            if (str_contains($query->sql, 'holidays')) {
                $count++;
            }
        });

        $this->actingAs($this->adminUser)->get(route('dashboard'))->assertOk();
        $first = $count;
        $this->assertGreaterThan(0, $first, 'Dashboard ne holidays query hi nahi chalai.');

        // 4 aur staff jodo - holiday queries wahi rehni chahiye.
        $this->makeEmployee('7113', 'Staff Three');
        $this->makeEmployee('7114', 'Staff Four');
        $this->makeEmployee('7115', 'Staff Five');
        $this->makeEmployee('7116', 'Staff Six');

        $count = 0;
        $this->actingAs($this->adminUser)->get(route('dashboard'))->assertOk();

        $this->assertSame($first, $count, 'Holiday queries staff barhne par barh gayi (N+1).');
    }

    // Q9: streamed employee CSV export.

    public function test_employee_export_streams_rows_and_sanitizes(): void
    {
        $this->makeEmployee('7117', 'Export One');
        $formula = $this->makeEmployee('7118', "\r=2+5");

        $response = $this->actingAs($this->adminUser)
            ->get(route('employees.export'))
            ->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();
        $this->assertStringContainsString('employee_id,name,email', $content);
        $this->assertStringContainsString('Export One', $content);
        $this->assertStringContainsString("'\r=2+5", $content);
        $this->assertNotNull($formula->fresh());
    }

    // R5 (red-team 2026-12-09): IT / Head super_admin ka record
    // nahi badal sakte.

    /** Update payload (form jaisa). */
    protected function updatePayload(Employee $employee, array $overrides = []): array
    {
        return array_merge([
            'employee_id' => $employee->employee_id,
            'name' => $employee->name,
            'designation' => $employee->designation,
            'email' => $employee->email,
            'department_id' => $employee->department_id,
            'shift_id' => $employee->shift_id,
            'campus' => $employee->campus,
            'is_active' => 1,
            'auto_checkout_enabled' => 0,
            'biometric_consent' => 0,
        ], $overrides);
    }

    /** Super admin target: power employee record AUR login dono par. */
    protected function makeSuperAdminTarget(string $code = '7201'): Employee
    {
        $employee = $this->makeEmployee($code, 'Super Admin');
        $employee->role = 'super_admin';
        $employee->designation = 'Head';
        $employee->email = 'super@uni.local';
        $employee->save();
        $this->makeUser('super@uni.local', $employee->fresh(), 'super_admin');

        return $employee->fresh();
    }

    public function test_it_cannot_edit_super_admin_record(): void
    {
        $target = $this->makeSuperAdminTarget();

        $this->actingAs($this->itUser)
            ->get(route('employees.edit', $target))
            ->assertForbidden();

        $this->actingAs($this->itUser)
            ->put(route('employees.update', $target), $this->updatePayload($target, [
                'name' => 'RT-NAME-IT',
                'email' => 'rt-it@example.com',
                'designation' => 'RT-MARKER-IT',
                'role' => 'admin',
            ]))
            ->assertForbidden();

        $fresh = $target->fresh();
        $this->assertSame('Super Admin', $fresh->name);
        $this->assertSame('super@uni.local', $fresh->email);
        $this->assertSame('Head', $fresh->designation);
        $this->assertSame('super_admin', $fresh->role);
    }

    public function test_head_cannot_edit_super_admin_record_same_department(): void
    {
        $target = $this->makeSuperAdminTarget();

        $this->actingAs($this->managerUser)
            ->get(route('employees.edit', $target))
            ->assertForbidden();

        $this->actingAs($this->managerUser)
            ->put(route('employees.update', $target), $this->updatePayload($target, [
                'designation' => 'RT-MARKER-HEAD',
                'role' => 'admin',
                'department_id' => $this->dept->id,
                'is_active' => 0,
            ]))
            ->assertForbidden();

        $fresh = $target->fresh();
        $this->assertSame('Head', $fresh->designation);
        $this->assertSame('super_admin', $fresh->role);
        $this->assertTrue((bool) $fresh->is_active);
    }

    public function test_hr_cannot_edit_super_admin_record(): void
    {
        $target = $this->makeSuperAdminTarget();

        $this->actingAs($this->hrUser)
            ->put(route('employees.update', $target), $this->updatePayload($target, [
                'name' => 'RT-NAME-HR',
                'designation' => 'RT-MARKER-HR',
            ]))
            ->assertForbidden();

        $fresh = $target->fresh();
        $this->assertSame('Super Admin', $fresh->name);
        $this->assertSame('Head', $fresh->designation);
    }

    public function test_plain_admin_cannot_edit_super_admin_record(): void
    {
        $target = $this->makeSuperAdminTarget();

        $this->actingAs($this->adminUser)
            ->put(route('employees.update', $target), $this->updatePayload($target, [
                'designation' => 'RT-MARKER-ADMIN',
            ]))
            ->assertForbidden();

        $this->assertSame('Head', $target->fresh()->designation);
    }

    public function test_super_admin_can_edit_super_admin_record(): void
    {
        $target = $this->makeSuperAdminTarget();
        $superUser = User::where('email', 'super@uni.local')->firstOrFail();

        $this->actingAs($superUser)
            ->put(route('employees.update', $target), $this->updatePayload($target, [
                'designation' => 'New Designation',
                'role' => 'super_admin',
            ]))
            ->assertRedirect(route('employees.index'));

        $this->assertSame('New Designation', $target->fresh()->designation);
    }

    public function test_admin_power_on_linked_login_only_is_protected(): void
    {
        // Power sirf login par hai (employee record par 'employee').
        $employee = $this->makeEmployee('7202', 'Login Admin');
        $this->makeUser('login-admin@uni.local', $employee, 'admin');

        $this->actingAs($this->itUser)
            ->put(route('employees.update', $employee), $this->updatePayload($employee, [
                'designation' => 'RT-MARKER-IT',
            ]))
            ->assertForbidden();

        $this->assertSame('Assistant', $employee->fresh()->designation);
    }

    public function test_hr_can_still_edit_ordinary_employee(): void
    {
        $employee = $this->makeEmployee('7203', 'Ordinary Staff');

        $this->actingAs($this->hrUser)
            ->put(route('employees.update', $employee), $this->updatePayload($employee, [
                'name' => 'Renamed Staff',
                'designation' => 'Senior Assistant',
            ]))
            ->assertRedirect(route('dashboard'));

        $fresh = $employee->fresh();
        $this->assertSame('Renamed Staff', $fresh->name);
        $this->assertSame('Senior Assistant', $fresh->designation);
    }

    public function test_it_view_aligns_with_edit(): void
    {
        $ordinary = $this->makeEmployee('7204', 'Ordinary Staff');
        $target = $this->makeSuperAdminTarget('7205');

        // Aam record: IT show nahi kar sakta (purana rule, yahi
        // rehta hai) lekin edit form khulta hai (HrChangeEmployeeId
        // jaisa) - show/edit ka farq yahan pehle se tested hai.
        $this->actingAs($this->itUser)
            ->get(route('employees.show', $ordinary))
            ->assertForbidden();
        $this->actingAs($this->itUser)
            ->get(route('employees.edit', $ordinary))
            ->assertOk();

        // Privileged record: na show, na edit - dono 403, is liye
        // jo record IT dekh nahi sakta, woh badal bhi nahi sakta.
        $this->actingAs($this->itUser)
            ->get(route('employees.show', $target))
            ->assertForbidden();
        $this->actingAs($this->itUser)
            ->get(route('employees.edit', $target))
            ->assertForbidden();
    }

    // Q9: pgsql timeout + prune index.

    public function test_pgsql_has_connect_timeout_option(): void
    {
        $options = config('database.connections.pgsql.options');

        $this->assertIsArray($options);
        $this->assertSame(5, $options[\PDO::ATTR_TIMEOUT]);
    }

    public function test_device_ingestion_logs_have_created_at_index(): void
    {
        $indexes = collect(Schema::getIndexes('device_ingestion_logs'));

        $found = $indexes->first(
            fn ($index) => $index['name'] === 'device_ingestion_logs_created_at_index'
        );

        $this->assertNotNull($found, 'created_at index missing on device_ingestion_logs.');
        $this->assertSame(['created_at'], $found['columns']);
    }
}
