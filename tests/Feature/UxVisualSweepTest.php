<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * UX visual sweep (Haroon approved 2026-12-12, review must-fix 5/6
 * aur should-fix 9/10/11/13/23/26): contrast fail walay rang khatam,
 * touch target min-h-11, Approve har jagah emerald-700, Cancel har
 * form par secondary button, focus ring sky-600, input border
 * slate-400, filter par sky Filter button aur active filter par Clear.
 *
 * WHAT THIS COVERS: view source scans (purani class kahin wapas na
 * aaye) aur do rendered pages par key classes.
 *
 * WHAT THIS DOES NOT COVER: asal rendered height/contrast browser
 * mein (woh Haroon ke laptop/phone par check hoga), tables ka mobile
 * scroll aur validation errors (doosre groups ka kaam hai).
 *
 * Run: php8.4 vendor/bin/phpunit --filter=UxVisualSweepTest
 */
class UxVisualSweepTest extends TestCase
{
    use RefreshDatabase;

    /** Saari Blade views ka source ek string mein. */
    protected function allViews(): string
    {
        $out = '';
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('views'))
        );
        foreach ($it as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $out .= file_get_contents($file->getPathname()) . "\n";
            }
        }

        return $out;
    }

    /** Must-fix 5: text-slate-400 (2.56:1) kahin nahi bacha. */
    public function test_no_slate_400_text_anywhere(): void
    {
        $this->assertStringNotContainsString('text-slate-400', $this->allViews());
    }

    /** Must-fix 6: emerald-600/amber-600 filled button kahin nahi.
     *  Chhote status dot/bar decorative hain, woh reh sakte hain,
     *  is liye sirf button/link tag wali class check hoti hai. */
    public function test_no_low_contrast_filled_buttons(): void
    {
        $views = $this->allViews();
        $this->assertDoesNotMatchRegularExpression(
            '/<(button|a)\b[^>]*class="[^"]*bg-(emerald|amber)-600[^"]*text-white/',
            $views
        );
        // Approve emerald-700 hai aur hover ek step gehra.
        $this->assertStringContainsString('bg-emerald-700', $views);
        $this->assertStringContainsString('hover:bg-emerald-800', $views);
        $this->assertStringContainsString('bg-amber-700', $views);
        $this->assertStringContainsString('hover:bg-amber-800', $views);
    }

    /** Item 13: focus ring sky-500 (2.77:1) khatam, sky-600 hai. */
    public function test_no_sky_500_focus_rings(): void
    {
        $views = $this->allViews();
        $this->assertStringNotContainsString('ring-sky-500', $views);
        $this->assertStringContainsString('ring-sky-600', $views);
    }

    /** Item 23: input par border-slate-300 nahi, slate-400 hai.
     *  Nav ke hover/focus border is se bahir hain, woh input nahi. */
    public function test_no_slate_300_borders_on_inputs(): void
    {
        $views = $this->allViews();
        $this->assertDoesNotMatchRegularExpression(
            '/<(input|select|textarea)\b[^>]*border-slate-300/',
            $views
        );
        $this->assertStringContainsString('border-slate-400', $views);
    }

    /** Items 9/10: teeno button components min-h-11 rakhte hain. */
    public function test_button_components_carry_min_height(): void
    {
        foreach (['primary-button', 'secondary-button', 'danger-button'] as $name) {
            $src = file_get_contents(resource_path("views/components/{$name}.blade.php"));
            $this->assertStringContainsString('min-h-11', $src, $name);
            $this->assertStringContainsString('py-2.5', $src, $name);
        }
    }

    /** Item 11: input radius rounded-md khatam, rounded-lg hai. */
    public function test_no_rounded_md_left(): void
    {
        $this->assertStringNotContainsString('rounded-md', $this->allViews());
    }

    /** Item 11: har filter form mein sky Filter button aur Clear hai.
     *  17 GET filter forms gin kar check karte hain. */
    public function test_every_filter_form_has_filter_button_and_clear(): void
    {
        $forms = [
            'audit-logs/index', 'departments/show', 'devices/index',
            'employees/index', 'holidays/index', 'leave-balances/index',
            'leave-encashment/index', 'leave-encashment/settings',
            'leaves/index', 'overtime-approvals/index',
            'punch-corrections/index', 'punches/index', 'reports/daily',
            'reports/monthly', 'security-roster/index',
            'shift-changes/index', 'users/index',
        ];
        foreach ($forms as $form) {
            $src = file_get_contents(resource_path("views/{$form}.blade.php"));
            $this->assertStringContainsString('>Filter<', $src, $form . ' Filter label');
            $this->assertStringContainsString('>Clear</a>', $src, $form . ' Clear link');
        }
    }

    /** Item 13: dropdown focus-out par band hota hai, aria-controls hai. */
    public function test_dropdown_closes_on_focus_out(): void
    {
        $src = file_get_contents(resource_path('views/components/dropdown.blade.php'));
        $this->assertStringContainsString('@focusout', $src);
        $this->assertStringContainsString('aria-controls', $src);
        $link = file_get_contents(resource_path('views/components/dropdown-link.blade.php'));
        $this->assertStringContainsString('focus-visible:ring-sky-600', $link);
        $this->assertStringContainsString('min-h-11', $link);
    }

    /** Rendered pages: dashboard freshness text-sm, leaves par
     *  emerald Approve aur sky Filter asal HTML mein. */
    public function test_rendered_pages_carry_the_new_classes(): void
    {
        $dept = Department::create(['name' => 'Computing Labs']);
        $shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);
        $adminEmp = Employee::create([
            'employee_id' => '7001', 'name' => 'Admin User',
            'designation' => 'Assistant', 'department_id' => $dept->id,
            'shift_id' => $shift->id, 'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $staffEmp = Employee::create([
            'employee_id' => '7002', 'name' => 'Staff User',
            'designation' => 'Assistant', 'department_id' => $dept->id,
            'shift_id' => $shift->id, 'campus' => 'CFD Campus',
            'is_active' => true,
        ]);
        $admin = User::factory()->create([
            'name' => 'Admin User', 'email' => 'admin@uni.local',
            'employee_id' => $adminEmp->id,
        ]);
        $admin->role = 'admin';
        $admin->save();
        Leave::create([
            'employee_id' => $staffEmp->id, 'type' => 'casual',
            'from_date' => '2026-12-07', 'to_date' => '2026-12-08',
            'reason' => 'Family function.', 'half_day' => false,
        ]);

        $dash = $this->actingAs($admin)->get(route('dashboard'));
        $dash->assertOk();
        $dash->assertSee('text-sm text-slate-600">Data as of', false);
        $dash->assertSee('min-h-11', false);
        $dash->assertDontSee('text-slate-400', false);

        $leaves = $this->actingAs($admin)->get(route('leaves.index'));
        $leaves->assertOk();
        // Approve emerald-700, sky wala Approve kahin nahi.
        $leaves->assertSee('bg-emerald-700', false);
        $leaves->assertSee('hover:bg-emerald-800', false);
        $this->assertMatchesRegularExpression(
            '/<button type="submit" class="[^"]*bg-sky-700[^"]*">\s*Filter\s*<\/button>/',
            $leaves->getContent()
        );

        // Holidays par year filter active ho to Clear dikhta hai.
        $holidays = $this->actingAs($admin)->get(route('holidays.index', ['year' => 2025]));
        $holidays->assertOk();
        $holidays->assertSee('>Clear</a>', false);
    }
}
