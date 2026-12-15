<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Team 5 UI/UX live review 2026-12-15 (headless Chromium, 1440px +
 * 390px, demo data). Live browser mein teen asal kharabiyan mili theen
 * jo static review se NAHI pakri gayi theen:
 *
 * 1. Alpine CSP build Blade ke complex expressions NAHI parh sakta
 *    (open.toString(), $el/$refs/window wali lines) - har page par
 *    "CSP Parser Error" aata tha, More menu Escape se band NAHI hota
 *    tha, aria-controls NAHI lagta tha, aur Profile ka password form
 *    hamesha khula rehta tha. Ab components app.js mein registered
 *    hain (dropdown/modal/passwordSection).
 * 2. Phone (390px) par 7 tables side-scroll karti theen (leaves,
 *    corrections, devices, shifts, users, audit-logs, import) -
 *    Haroon ke no-scrollbar rule ke khilaf. Ab max-md:table-fixed hai.
 * 3. Delete-account password input ka id section ke id="password" se
 *    takrata tha, is liye label input se NAHI jurta tha.
 *
 * Ye tests wahi teen cheezein dobara tootne se rokte hain. Ye sirf
 * dikhawa/markup check karte hain, data ya hisaab NAHI badalte.
 *
 * Run: php artisan test --filter=UxLiveReview20261215Test
 */
class UxLiveReview20261215Test extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::create(['name' => 'Computing Labs']);
        $shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
            'grace_minutes' => 15,
        ]);
        $employee = Employee::create([
            'employee_id' => '7001', 'name' => 'Admin User',
            'department_id' => $dept->id, 'shift_id' => $shift->id,
            'email' => 'admin@uni.local', 'is_active' => true,
        ]);
        $this->adminUser = User::create([
            'name' => 'Admin User', 'email' => 'admin@uni.local',
            'password' => Hash::make('AdminPass12345'),
        ]);
        DB::table('users')->where('id', $this->adminUser->id)
            ->update(['role' => 'super_admin', 'employee_id' => $employee->id]);
        DB::table('employees')->where('id', $employee->id)
            ->update(['role' => 'super_admin']);
        // Role rights ke default seed ke baghair kuch pages 403 dete
        // hain (maslan audit-logs) - asal setup mein ye seed chalta hai.
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->adminUser = $this->adminUser->fresh();
    }

    public function test_no_csp_unsafe_alpine_expressions_in_views(): void
    {
        // CSP parser dot wala method NAHI parhta - aria-expanded ke
        // liye ternary lazmi hai, open.toString() dobara NAHI aana.
        $views = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('views'))
        );
        foreach ($views as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $this->assertStringNotContainsString(
                    'open.toString()',
                    file_get_contents($file->getPathname()),
                    $file->getPathname().' mein CSP-unsafe open.toString() hai'
                );
            }
        }
    }

    public function test_alpine_components_registered_in_app_js(): void
    {
        // Blade sirf naam bulata hai, asal kaam app.js ke registered
        // components karte hain - teeno naam maujood honay chahiyein.
        $js = file_get_contents(resource_path('js/app.js'));
        foreach (["Alpine.data('dropdown'", "Alpine.data('modal'", "Alpine.data('passwordSection'"] as $needle) {
            $this->assertStringContainsString($needle, $js);
        }
    }

    public function test_profile_password_form_collapsed_and_delete_input_labelled(): void
    {
        $response = $this->actingAs($this->adminUser)->get('/profile');

        $response->assertOk();
        // Password form registered component se band rehta hai,
        // window wala purana expression NAHI hona chahiye.
        $response->assertSee('passwordSection(false)', false);
        $response->assertDontSee('window.location.hash', false);
        // Delete password ka apna id hai taake label sahi jure -
        // section id="password" se takrao NAHI hona chahiye.
        $response->assertSee('id="delete_password"', false);
        $response->assertSee('for="delete_password"', false);
    }

    public function test_phone_tables_use_table_fixed(): void
    {
        // Jin 7 pages ki tables phone par side-scroll karti theen,
        // un par max-md:table-fixed lazmi hai.
        foreach (['/leaves', '/punch-corrections', '/devices', '/shifts', '/users', '/audit-logs', '/employees/import'] as $path) {
            $response = $this->actingAs($this->adminUser)->get($path);
            $this->assertSame(200, $response->getStatusCode(), $path.' par 200 expected tha');
            $response->assertSee('max-md:table-fixed', false);
        }
    }
}
