<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Punch filter (Haroon, 2026-12-07): Attendance page ka Filter
 * button "kaam nahi kar raha" lagta tha - khaali list par click
 * karne se page bilkul waisa hi dikhta tha, koi batata hi nahi
 * tha ke filter laga ya nahi.
 *
 * WHAT THIS COVERS: employee / single date / month / From-To
 * filters sahi rows dikhate hain; khaali filter submit karne
 * par saaf URL par redirect hota hai; filter ki values form
 * mein wapas dikhti hain (sticky); result count line dikhti
 * hai; Filter button asli primary action hai.
 *
 * WHAT THIS DOES NOT COVER: role scoping (PunchesDelegationScopeTest
 * mein hai), ADMS ingestion (AdmsIngestionTest mein hai), aur
 * manual punch validation (store wale tests mein hai).
 *
 * Run: php8.4 vendor/bin/phpunit --filter=PunchFilterTest
 */
class PunchFilterTest extends TestCase
{
    use RefreshDatabase;

    protected Department $deptLabs;
    protected Department $deptSecurity;
    protected Shift $shift;
    protected User $hrUser;
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptLabs = Department::create(['name' => 'Computing Labs']);
        $this->deptSecurity = Department::create(['name' => 'Security']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $emp1 = $this->makeEmployee('7001', 'Ali One', $this->deptLabs);
        $emp2 = $this->makeEmployee('7002', 'Guard Bee', $this->deptSecurity);
        $emp3 = $this->makeEmployee('7003', 'Labs Staff', $this->deptLabs);

        $this->hrUser = $this->makeUser('hr@uni.local', $emp1, 'hr');
        // Admin ko doosra employee link karna hai - users.employee_id
        // unique hai, ek employee par do login nahi bante.
        $this->adminUser = $this->makeUser('admin@uni.local', $emp2, 'admin');

        // 7001: 5 Dec (In + Out), 7002: 6 Dec (In), 7003: 20 Nov (In).
        AttendancePunch::create(['employee_id' => '7001', 'punch_time' => '2026-12-05 09:00:00', 'punch_type' => 'in', 'source' => 'biometric']);
        AttendancePunch::create(['employee_id' => '7001', 'punch_time' => '2026-12-05 17:00:00', 'punch_type' => 'out', 'source' => 'biometric']);
        AttendancePunch::create(['employee_id' => '7002', 'punch_time' => '2026-12-06 09:00:00', 'punch_type' => 'in', 'source' => 'biometric']);
        AttendancePunch::create(['employee_id' => '7003', 'punch_time' => '2026-11-20 09:00:00', 'punch_type' => 'in', 'source' => 'biometric']);
    }

    protected function makeEmployee(string $code, string $name, Department $dept): Employee
    {
        $employee = Employee::create([
            'employee_id' => $code,
            'name' => $name,
            'designation' => 'Assistant',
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

    /** Employee ID filter sirf us employee ki punches dikhata hai. */
    public function test_filter_by_employee_id_shows_only_that_employee(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('punches.index', ['employee_id' => '7001']))
            ->assertOk()
            ->assertSee('ID 7001')
            ->assertDontSee('ID 7002')
            ->assertDontSee('ID 7003');
    }

    /** Single date filter sirf us din ki punches dikhata hai. */
    public function test_filter_by_single_date_shows_only_that_day(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('punches.index', ['date' => '2026-12-05']))
            ->assertOk()
            ->assertSee('ID 7001')
            ->assertDontSee('ID 7002')
            ->assertDontSee('ID 7003');
    }

    /** Month filter sirf us mahine ki punches dikhata hai. */
    public function test_filter_by_month_shows_only_that_month(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('punches.index', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('ID 7001')
            ->assertSee('ID 7002')
            ->assertDontSee('ID 7003');
    }

    /** From-To range sirf us range ki punches dikhata hai. */
    public function test_filter_by_from_to_range_shows_only_that_range(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('punches.index', ['from' => '2026-12-06', 'to' => '2026-12-06']))
            ->assertOk()
            ->assertSee('ID 7002')
            ->assertDontSee('ID 7001')
            ->assertDontSee('ID 7003');
    }

    /** Filter lagane par values form mein wapas dikhti hain. */
    public function test_filter_values_stay_in_the_form_after_submit(): void
    {
        $this->actingAs($this->adminUser)
            ->get(route('punches.index', ['employee_id' => '7001', 'date' => '2026-12-05']))
            ->assertOk()
            ->assertSee('value="7001"', false)
            ->assertSee('value="2026-12-05"', false);
    }

    /** Khaali filter submit karne par saaf URL par redirect hota hai. */
    public function test_empty_filter_submit_redirects_to_clean_url(): void
    {
        $this->actingAs($this->adminUser)
            ->get('/punches?employee_id=&date=&month=&from=&to=')
            ->assertRedirect(route('punches.index'));
    }

    /** Filter button asli primary action hai, halka white button nahi. */
    public function test_filter_button_is_a_primary_submit_button(): void
    {
        // Poora button tag + "Filter" text ek saath check karna hai -
        // sirf class dhoondne se upar wala "Save Punch" button bhi
        // match ho jata hai (us ki class bhi bg-sky-700 hai).
        // UX sweep 2026-12-12: button ab x-primary-button component
        // hai (min-h-11, py-2.5, ring-sky-600), is liye purani exact
        // class string ki jagah regex se tag + label check hota hai.
        $response = $this->actingAs($this->hrUser)
            ->get(route('punches.index'))
            ->assertOk();
        $this->assertMatchesRegularExpression(
            '/<button type="submit" class="[^"]*min-h-11[^"]*bg-sky-700[^"]*">\s*Filter\s*<\/button>/',
            $response->getContent()
        );
    }

    /** Result count line batati hai ke kitni punches dikh rahi hain. */
    public function test_result_count_line_shows_how_many_punches_match(): void
    {
        $this->actingAs($this->hrUser)
            ->get(route('punches.index'))
            ->assertOk()
            ->assertSee('Showing 4 punches');

        $this->actingAs($this->hrUser)
            ->get(route('punches.index', ['month' => '2026-12']))
            ->assertOk()
            ->assertSee('Showing 3 punches matching these filters');
    }

    /** Filter se kuch na mile to filtered empty state dikhta hai. */
    public function test_filtered_empty_state_when_nothing_matches(): void
    {
        $this->actingAs($this->hrUser)
            ->get(route('punches.index', ['date' => '2026-12-25']))
            ->assertOk()
            ->assertSee('No punches found for this search')
            ->assertSee('Clear');
    }
}
