<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * UI/UX review 2026-12-12, Group B: must-fix 3 (tables fit phones),
 * should-fix 16 (numeric right + tabular), 17 (px-4 + standard header),
 * 22 (decide rows wrap).
 *
 * Phone par secondary columns hidden md:table-cell se chhupte hain aur
 * un ki maloomat primary cell ki md:hidden doosri line mein aati hai;
 * Actions hamesha phone par dikhta hai. Monthly report aur security
 * roster phone par stacked cards hain, table md se upar. Ye tests
 * dikhawa check karte hain, data ya hisaab nahi badalte.
 *
 * Run: php artisan test --filter=UxTablesMobileTest
 * (Uses the phpunit.xml SQLite in-memory database; never run against
 * the live database.)
 */
class UxTablesMobileTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;

    protected Shift $shift;

    protected Employee $staffEmployee;

    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
            'grace_minutes' => 15,
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');
        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'super_admin');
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

    protected function makePendingLeave(): Leave
    {
        return Leave::create([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-07',
            'to_date' => '2026-12-08',
            'reason' => 'Family function.',
            'half_day' => false,
        ]);
    }

    /** Employees: secondary columns phone par chhupte hain, maloomat doosri line mein, Actions dikhta hai. */
    public function test_employees_table_fits_phone(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('employees.index'));

        $response->assertOk();
        $response->assertSee('hidden md:table-cell px-4 py-3', false);
        $response->assertSee('md:hidden', false);
        $response->assertSee('Assistant');
        $response->assertSee('Day Shift');
        $response->assertDontSee('whitespace-nowrap px-4', false);
        $response->assertSee('Edit');
    }

    /** Leaves: reason/status phone par doosri line mein, decide note wrap hota hai. */
    public function test_leaves_table_and_decide_row_fit_phone(): void
    {
        $this->makePendingLeave();

        $response = $this->actingAs($this->adminUser)->get(route('leaves.index'));

        $response->assertOk();
        $response->assertSee('hidden md:table-cell', false);
        $response->assertSee('Family function.');
        // Merge note: Group C ne input radius rounded-md se rounded-lg kar diya,
        // is liye pin bhi rounded-lg hai - phone width wali baat wahi hai.
        $response->assertSee('w-full rounded-lg sm:w-56', false);
        $response->assertSee('flex flex-wrap items-center gap-2', false);
        $response->assertDontSee('class="w-56', false);
        // Balances mini table numeric hai: right aligned tabular numbers.
        $response->assertSee('text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums', false);
    }

    /** Punches: source/verification/note phone par doosri line mein, correction link phone par bhi hai. */
    public function test_punches_table_fits_phone(): void
    {
        Device::create([
            'name' => 'Main Gate K40', 'brand' => 'ZKTeco', 'model' => 'K40 Pro',
            'serial' => 'K40-001', 'ip_address' => '192.168.1.20', 'port' => 4370,
            'connection_type' => 'adms_push', 'is_active' => true,
        ]);
        AttendancePunch::create([
            'employee_id' => $this->staffEmployee->employee_id,
            'punch_time' => '2026-12-07 09:00:00', 'punch_type' => 'in',
            'source' => 'biometric', 'device_serial' => 'K40-001',
        ]);

        $hrUser = $this->makeUser('hr@uni.local', $this->makeEmployee('7005', 'HR User'), 'hr');
        $response = $this->actingAs($hrUser)->get(route('punches.index'));

        $response->assertOk();
        $response->assertSee('hidden md:table-cell', false);
        $response->assertDontSee('whitespace-nowrap px-4', false);
        // Ek link desktop cell mein, ek phone wali doosri line mein.
        $this->assertGreaterThanOrEqual(2, substr_count($response->getContent(), 'Request correction'));
    }

    /** Monthly: phone par stacked cards, table md se upar, numbers right tabular. */
    public function test_monthly_report_cards_on_phone_table_on_desktop(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('reports.monthly'));

        $response->assertOk();
        $response->assertSee('space-y-3 md:hidden', false);
        $response->assertSee('hidden overflow-x-auto md:block', false);
        $response->assertSee('text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums', false);
        $response->assertSee('px-4 py-4 text-right tabular-nums', false);
        // Staff card mein bhi hai aur table mein bhi, koi number ghayab nahi.
        $this->assertGreaterThanOrEqual(2, substr_count($response->getContent(), 'Staff User'));
    }

    /** Shifts + devices: secondary columns chhupte hain, maloomat doosri line mein. */
    public function test_shifts_and_devices_tables_fit_phone(): void
    {
        Device::create([
            'name' => 'Main Gate K40', 'brand' => 'ZKTeco', 'model' => 'K40 Pro',
            'serial' => 'K40-001', 'ip_address' => '192.168.1.20', 'port' => 4370,
            'connection_type' => 'adms_push', 'is_active' => true,
        ]);

        $shifts = $this->actingAs($this->adminUser)->get(route('shifts.index'));
        $shifts->assertOk();
        $shifts->assertSee('hidden md:table-cell', false);
        $shifts->assertSee('Grace 15 min');
        $shifts->assertSee('tabular-nums', false);

        $devices = $this->actingAs($this->adminUser)->get(route('devices.index'));
        $devices->assertOk();
        $devices->assertSee('hidden md:table-cell', false);
        $devices->assertSee('192.168.1.20');
        $devices->assertSee('Ingestion');
    }

    /** Balances: entitled form phone par bhi hai aur wrap hota hai, numbers right tabular. */
    public function test_leave_balances_table_fits_phone(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('leave-balances.index'));

        $response->assertOk();
        $response->assertSee('hidden md:table-cell', false);
        $response->assertSee('flex flex-wrap items-center justify-end gap-2', false);
        $response->assertSee('w-16 rounded-lg sm:w-20', false);
        $response->assertSee('tabular-nums', false);
    }

    /** leaves/show decide rows: note input phone par poori width, button neeche wrap. */
    public function test_leave_show_decide_rows_wrap_on_phone(): void
    {
        $leave = $this->makePendingLeave();

        $response = $this->actingAs($this->adminUser)->get(route('leaves.show', $leave));

        $response->assertOk();
        // Merge note: Group C ne input radius rounded-md se rounded-lg kar diya,
        // is liye pin bhi rounded-lg hai - phone width wali baat wahi hai.
        $response->assertSee('w-full rounded-lg sm:w-56', false);
        $response->assertSee('flex flex-wrap items-center gap-2', false);
        $response->assertDontSee('class="w-56', false);
    }

    /** Roster: phone par guard cards, table md se upar, saat din dono mein. */
    public function test_security_roster_cards_on_phone(): void
    {
        $security = Department::create(['name' => 'Security']);
        $guard = Employee::create([
            'employee_id' => '7019', 'name' => 'Guard One', 'designation' => 'Guard',
            'department_id' => $security->id, 'shift_id' => $this->shift->id,
            'campus' => 'CFD Campus', 'is_active' => true,
        ]);
        $guard->role = 'employee';
        $guard->save();

        $response = $this->actingAs($this->adminUser)->get(route('security-roster.index'));

        $response->assertOk();
        $response->assertSee('mt-4 space-y-3 md:hidden', false);
        $response->assertSee('mt-4 hidden overflow-x-auto md:block', false);
        $this->assertGreaterThanOrEqual(2, substr_count($response->getContent(), 'Guard One'));
    }

    /**
     * Saari tables ka source scan: koi nowrap cell nahi, har header
     * standard px-4 class par hai, har cell px-4 hai, aur har table ya
     * to secondary columns chhupati hai, ya phone par card hai, ya
     * pehle se 4 ya kam column ki hai. Email layout tables is scan se
     * bahar hain, wo app tables nahi hain.
     */
    public function test_every_table_source_fits_phone(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('views'))
        );

        $tableCount = 0;
        foreach ($files as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $path = str_replace('\\', '/', $file->getPathname());
            if (str_contains($path, '/emails/')) {
                continue;
            }
            $source = file_get_contents($path);
            if (! preg_match_all('/<table\b.*?<\/table>/s', $source, $tables)) {
                continue;
            }
            foreach ($tables[0] as $table) {
                $tableCount++;
                $this->assertStringNotContainsString(
                    'whitespace-nowrap', $table,
                    "nowrap cell reh gaya: {$path}"
                );
                preg_match_all('/<th\b[^>]*class="([^"]*)"/', $table, $headers);
                foreach ($headers[1] as $headerClass) {
                    $this->assertMatchesRegularExpression('/(^| )(px-4 py-3|px-3 py-3 sm:px-4)( |$)/', $headerClass, "header standard nahi: {$path}");
                    $this->assertStringContainsString(
                        'text-xs font-semibold uppercase tracking-wider text-slate-600',
                        $headerClass, "header standard nahi: {$path}"
                    );
                }
                preg_match_all('/<td\b[^>]*class="([^"]*)"/', $table, $cells);
                foreach ($cells[1] as $cellClass) {
                    $this->assertMatchesRegularExpression(
                        '/(^| )(px-4|px-3)( |$)/', $cellClass,
                        "cell px-4/px-3 nahi: {$path} [{$cellClass}]"
                    );
                }
                $visibleOnPhone = 0;
                foreach ($headers[1] as $headerClass) {
                    if (! str_contains($headerClass, 'hidden md:table-cell')) {
                        $visibleOnPhone++;
                    }
                }
                $isCardOnPhone = str_contains($source, 'hidden overflow-x-auto md:block');
                $this->assertTrue(
                    $visibleOnPhone <= 4 || $isCardOnPhone,
                    "table phone par side-scroll karegi ({$visibleOnPhone} columns): {$path}"
                );
            }
        }

        // 37 app tables + leaves/create ki chhoti balance table.
        $this->assertSame(38, $tableCount);
    }
}
