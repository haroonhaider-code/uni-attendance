<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * UI/UX fix group D (review 2026-12-12, must-fix 7 aur 8,
 * should-fix 15 aur 19): har field ke neeche usi field ka error,
 * summary par role="alert", aria-invalid/aria-describedby ki wiring,
 * required star aur required attribute ka hamesha milna, department
 * manager dashboard par ek shared "Decision note", aur sky/slate
 * pagination bare buttons ke saath. Yeh tests sirf dikhawa check
 * karte hain, server validation kamzor karna in ka kaam nahi.
 *
 * Run: php8.4 artisan test --filter=UxFormsValidationTest
 * (phpunit.xml wali SQLite in-memory database; live database par
 * kabhi nahi chalana.)
 */
class UxFormsValidationTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;

    protected Shift $shift;

    protected Employee $staffEmployee;

    protected User $adminUser;

    protected User $managerUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $managerEmployee = $this->makeEmployee('7010', 'Manager User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'super_admin');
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

    /** Galat employee create: error summary bhi, har field ke neeche bhi. */
    public function test_employee_create_shows_field_errors_with_aria(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->followingRedirects()
            ->from(route('employees.create'))
            ->post(route('employees.store'), [
                'employee_id' => '',
                'name' => '',
                'email' => 'not-an-email',
                'role' => 'employee',
            ]);

        $response->assertOk();
        $response->assertSee('role="alert"', false);
        $response->assertSee('id="employee_id-error"', false);
        $response->assertSee('aria-invalid="true" aria-describedby="employee_id-error"', false);
        $response->assertSee('id="name-error"', false);
        $response->assertSee('aria-invalid="true" aria-describedby="name-error"', false);
        $response->assertSee('id="email-error"', false);
        // Field ka error usi field ke baad aata hai, sirf upar nahi.
        $response->assertSeeInOrder(['name="employee_id"', 'id="employee_id-error"'], false);
    }

    /** Galat employee edit: wahi pattern edit form par bhi. */
    public function test_employee_edit_shows_field_errors_with_aria(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->followingRedirects()
            ->from(route('employees.edit', $this->staffEmployee))
            ->put(route('employees.update', $this->staffEmployee), [
                'employee_id' => '',
                'name' => '',
                'role' => 'employee',
            ]);

        $response->assertOk();
        $response->assertSee('role="alert"', false);
        $response->assertSee('id="employee_id-error"', false);
        $response->assertSee('aria-invalid="true" aria-describedby="employee_id-error"', false);
        $response->assertSee('id="name-error"', false);
        $response->assertSee('aria-invalid="true" aria-describedby="name-error"', false);
    }

    /** Galat device create aur edit: connection type par bhi field error. */
    public function test_device_create_and_edit_show_field_errors_with_aria(): void
    {
        $create = $this->actingAs($this->adminUser)
            ->followingRedirects()
            ->from(route('devices.create'))
            ->post(route('devices.store'), [
                'name' => '',
                'brand' => '',
                'connection_type' => '',
            ]);

        $create->assertOk();
        $create->assertSee('role="alert"', false);
        $create->assertSee('id="name-error"', false);
        $create->assertSee('aria-invalid="true" aria-describedby="brand-error"', false);
        $create->assertSee('id="connection_type-error"', false);
        $create->assertSee('aria-invalid="true" aria-describedby="connection_type-error"', false);

        $device = Device::create([
            'name' => 'K40 Pro',
            'brand' => 'ZKTeco',
            'connection_type' => 'adms_push',
        ]);

        $edit = $this->actingAs($this->adminUser)
            ->followingRedirects()
            ->from(route('devices.edit', $device))
            ->put(route('devices.update', $device), [
                'name' => '',
                'brand' => '',
                'connection_type' => '',
            ]);

        $edit->assertOk();
        $edit->assertSee('role="alert"', false);
        $edit->assertSee('id="name-error"', false);
        $edit->assertSee('aria-invalid="true" aria-describedby="name-error"', false);
        $edit->assertSee('id="connection_type-error"', false);
    }

    /** Galat leave create: tareekh aur employee par field error. */
    public function test_leave_create_shows_field_errors_with_aria(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->followingRedirects()
            ->from(route('leaves.create'))
            ->post(route('leaves.store'), [
                'employee_id' => '',
                'type' => 'casual',
                'from_date' => '',
                'to_date' => '',
            ]);

        $response->assertOk();
        $response->assertSee('role="alert"', false);
        $response->assertSee('id="employee_id-error"', false);
        $response->assertSee('aria-invalid="true" aria-describedby="from_date-error"', false);
        $response->assertSee('id="to_date-error"', false);
        $response->assertSee('aria-invalid="true" aria-describedby="to_date-error"', false);
    }

    /**
     * Har summary-only file mein role="alert" ho, aur required star
     * aur required attribute hamesha milein. rate_per_day is se bahar
     * hai: us ka star sirf encashment ON hone par dikhta hai aur
     * server bhi sirf tab lazmi karta hai, hamesha nahi.
     */
    public function test_required_marks_agree_and_summaries_alert(): void
    {
        $views = resource_path('views');
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($views));
        $mismatches = [];
        $summaries = 0;

        foreach ($files as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $relative = str_replace($views.DIRECTORY_SEPARATOR, '', $file->getPathname());
            $top = explode(DIRECTORY_SEPARATOR, $relative)[0];
            if (in_array($top, ['components', 'layouts', 'emails', 'errors', 'vendor'], true)) {
                continue;
            }
            $blade = file_get_contents($file->getPathname());

            if (str_contains($blade, '$errors->any()')) {
                $summaries++;
                if (! preg_match('/\$errors->any\(\)\s*\)\s*<div\b[^>]*role="alert"/', $blade)) {
                    $mismatches[] = $relative.': summary without role=alert';
                }
            }

            // Label for=id se star pakro (aam label aur x-input-label dono).
            $labels = [];
            if (preg_match_all('/<label\b[^>]*\bfor="([^"]+)"[^>]*>(.*?)<\/label>/s', $blade, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $labels[$match[1]][] = trim(strip_tags($match[2]));
                }
            }
            if (preg_match_all('/<x-input-label\b[^>]*>/', $blade, $matches)) {
                foreach ($matches[0] as $tag) {
                    if (preg_match('/\bfor="([^"]+)"/', $tag, $for)
                        && preg_match("/__\('([^']*)'\)/", $tag, $value)) {
                        $labels[$for[1]][] = $value[1];
                    }
                }
            }

            if (! preg_match_all('/<(input|select|textarea|x-text-input)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/', $blade, $matches)) {
                continue;
            }
            foreach ($matches[0] as $tag) {
                $type = preg_match('/\btype="([^"]+)"/', $tag, $m) ? strtolower($m[1]) : 'text';
                if (in_array($type, ['hidden', 'checkbox', 'radio'], true)) {
                    continue;
                }
                $id = preg_match('/(?<![\w:-])id="([^"]+)"/', $tag, $m) ? $m[1] : null;
                if ($id === 'rate_per_day') {
                    continue;
                }
                // Quoted values hata kar required dekho, warna placeholder
                // ke "required" lafz se ghalat nateeja aata hai.
                $bare = preg_replace('/"[^"]*"/', '""', $tag);
                $required = (bool) preg_match('/(?<![\w-])required(?![\w-])/', $bare);
                $star = false;
                foreach ($labels[$id] ?? [] as $label) {
                    $star = $star || str_ends_with(rtrim($label), '*');
                }
                // Reject wale note par "(required)" placeholder hi nishan hai.
                $marked = $star || str_contains($tag, '(required)');
                if ($star !== $required && ! ($required && $marked)) {
                    $name = preg_match('/\bname="([^"]+)"/', $tag, $m) ? $m[1] : '?';
                    $mismatches[] = $relative.': '.$name.' star='.($star ? 'yes' : 'no')
                        .' required='.($required ? 'yes' : 'no');
                }
            }
        }

        $this->assertGreaterThanOrEqual(38, $summaries);
        $this->assertSame([], $mismatches);
    }

    /** Department manager: ek labelled shared Decision note, do boxes nahi. */
    public function test_department_manager_dashboard_has_one_shared_decision_note(): void
    {
        $leave = Leave::create([
            'employee_id' => $this->staffEmployee->id,
            'type' => 'casual',
            'from_date' => '2026-12-14',
            'to_date' => '2026-12-15',
            'reason' => 'Family function.',
            'half_day' => false,
        ]);

        $response = $this->actingAs($this->managerUser)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee('Decision note');
        $response->assertSee('for="decision-note-'.$leave->id.'"', false);
        $this->assertSame(1, substr_count($response->getContent(), 'name="decision_note"'));
        $response->assertSee('formaction="'.route('leaves.reject', $leave).'"', false);
        $response->assertDontSee('placeholder="Note (optional)"', false);
        $response->assertDontSee('aria-label="Approval note"', false);
    }

    /** Pagination sky/slate hai, button 44px, dark-mode class koi nahi. */
    public function test_pagination_uses_sky_slate_large_targets(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            Department::create(['name' => 'Department '.$i]);
        }

        $response = $this->actingAs($this->adminUser)->get(route('departments.index'));

        $response->assertOk();
        $response->assertSee('min-h-11 min-w-11', false);
        $response->assertSee('bg-sky-700', false);
        $response->assertSee('border-slate-300', false);
        $response->assertSee('aria-current="page"', false);
        $response->assertDontSee('dark:', false);
    }
}
