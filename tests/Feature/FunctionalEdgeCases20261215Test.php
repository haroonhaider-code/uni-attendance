<?php
namespace Tests\Feature;
use App\Models\{AttendancePunch,Department,Employee,Holiday,Leave,PunchCorrectionRequest,RolePermission,Shift,User};
use App\Services\{OvertimeApprovalService,WorkSchedule};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

// Regression tests - Team 4, 2026-12-15. Pehle failing probe se
// reproduce kiye gaye bugs. Isolated test data only.
class FunctionalEdgeCases20261215Test extends TestCase
{
    use RefreshDatabase;
    protected Department $dept; protected Shift $shift; protected User $admin;
    protected function setUp(): void {
        parent::setUp();
        Carbon::setTestNow('2026-12-14 10:00:00'); // Monday
        $this->dept = Department::create(['name'=>'Computing Labs']);
        $this->shift = Shift::create(['name'=>'Day','start_time'=>'09:00','late_time'=>'10:00','min_exit_time'=>'14:00','end_time'=>'17:00','off_days'=>[6,7]]);
        $ae = $this->emp('7001','Admin',true);
        $this->admin = User::factory()->create(['name'=>'Admin','email'=>'a@uni.local','employee_id'=>$ae->id]);
        $this->admin->role='admin'; $this->admin->save();
    }
    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }
    protected function emp(string $code,string $name,bool $consent=false,?Shift $shift=null): Employee {
        $e = Employee::create(['employee_id'=>$code,'name'=>$name,'designation'=>'Assistant','department_id'=>$this->dept->id,'shift_id'=>($shift??$this->shift)->id,'campus'=>'CFD Campus','is_active'=>true]);
        $e->role='employee'; $e->biometric_consent=$consent; $e->biometric_consent_at=$consent?now():null; $e->save();
        return $e->fresh();
    }
    protected function punch(Employee $e,string $time,string $type): void {
        AttendancePunch::create(['employee_id'=>$e->employee_id,'punch_time'=>$time,'punch_type'=>$type,'source'=>'manual','device_serial'=>null]);
    }
    protected function correction(Employee $e,string $date,?string $in,?string $out): PunchCorrectionRequest {
        $c = PunchCorrectionRequest::create(['employee_id'=>$e->id,'date'=>$date,'claimed_in'=>$in,'claimed_out'=>$out,'punch_type'=>$in&&$out?'both':($in?'in':'out'),'reason'=>'Missed']);
        $c->status='pending'; $c->save(); return $c->fresh();
    }
    protected function nightShift(): Shift {
        return Shift::create(['name'=>'Night','start_time'=>'20:00','late_time'=>'20:30','min_exit_time'=>'03:00','end_time'=>'04:00','off_days'=>[],'is_night_shift'=>true]);
    }

    // Night guard sirf Out bhoola: shift-day date par out-only correction approve honi chahiye
    // aur Out agle din subah banna chahiye (both-claimed wala hisaab).
    public function test_night_out_only_correction_on_shift_day(): void {
        $guard = $this->emp('7002','Guard',true,$this->nightShift());
        $this->punch($guard,'2026-12-13 20:05:00','in');
        $c = $this->correction($guard,'2026-12-13',null,'04:00');
        $this->actingAs($this->admin)->post(route('punch-corrections.approve',$c))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendance_punches',['employee_id'=>'7002','punch_type'=>'out','punch_time'=>'2026-12-14 04:00:00']);
    }

    // Night shift mein In == Out matlab 24 ghante ki duty - approve nahi hona chahiye / file nahi hona chahiye.
    public function test_night_equal_in_out_not_24h(): void {
        $guard = $this->emp('7002','Guard',true,$this->nightShift());
        $user = User::factory()->create(['name'=>'Guard','email'=>'g@uni.local','employee_id'=>$guard->id]);
        $this->actingAs($user)->post(route('punch-corrections.store'),[
            'employee_id'=>$guard->id,'date'=>'2026-12-13','claimed_in'=>'20:00','claimed_out'=>'20:00','reason'=>'x',
        ])->assertSessionHasErrors();
        $this->assertDatabaseCount('punch_correction_requests',0);
    }

    // Joining date se pehle ki correction approve ho kar punch nahi banana chahiye.
    public function test_correction_before_joining_date_refused(): void {
        $e = $this->emp('7002','Staff',true);
        $e->joining_date='2026-12-01'; $e->save();
        $c = $this->correction($e,'2026-11-20','09:00','17:00');
        $this->actingAs($this->admin)->post(route('punch-corrections.approve',$c))->assertSessionHasErrors('correction');
        $this->assertDatabaseCount('attendance_punches',0);
    }

    // Manual punch bhi joining se pehle nahi lagna chahiye.
    public function test_manual_punch_before_joining_refused(): void {
        $e = $this->emp('7002','Staff',true);
        $e->joining_date='2026-12-01'; $e->save();
        $this->actingAs($this->admin)->post(route('punches.store'),[
            'employee_id'=>'7002','punch_time'=>'2026-11-20T09:00','punch_type'=>'in','note'=>'x',
        ])->assertSessionHasErrors();
        $this->assertDatabaseCount('attendance_punches',0);
    }




    // Approved leave par nayi holiday add karna confirm guard ke baghair nahi hona chahiye
    // (move/delete par guard hai, add par nahi - asymmetry).
    public function test_adding_holiday_on_approved_leave_needs_confirm(): void {
        $e = $this->emp('7002','Staff',true);
        $leave = Leave::create(['employee_id'=>$e->id,'type'=>'casual','from_date'=>'2026-12-16','to_date'=>'2026-12-18','reason'=>'x']);
        $leave->status='approved'; $leave->save();
        $this->actingAs($this->admin)->post(route('holidays.store'),['date'=>'2026-12-17','name'=>'New Holiday'])
            ->assertSessionHasErrors('holiday');
        $this->assertDatabaseCount('holidays',0);
    }

    // Approved leave cancel par utne hi din wapas hon jitne consume hue thay,
    // chahe beech mein holiday add ho gayi ho.
    public function test_cancel_releases_exactly_consumed_days(): void {
        $e = $this->emp('7002','Staff',true);
        $user = User::factory()->create(['name'=>'Staff','email'=>'s@uni.local','employee_id'=>$e->id]);
        $this->actingAs($user)->post(route('leaves.store'),['employee_id'=>$e->id,'type'=>'casual','from_date'=>'2026-12-16','to_date'=>'2026-12-18','reason'=>'x'])->assertSessionHasNoErrors();
        $leave = Leave::firstOrFail();
        $this->actingAs($this->admin)->post(route('leaves.approve',$leave))->assertSessionHasNoErrors();
        $this->assertSame(3.0,(float)\App\Models\LeaveBalance::where('employee_id',$e->id)->where('type','casual')->where('year',2026)->value('used'));
        Holiday::create(['date'=>'2026-12-17','name'=>'Late Holiday']);
        $this->actingAs($this->admin)->post(route('leaves.cancel',$leave),['decision_note'=>'cancel'])->assertSessionHasNoErrors();
        $this->assertSame(0.0,(float)\App\Models\LeaveBalance::where('employee_id',$e->id)->where('type','casual')->where('year',2026)->value('used'));
    }


    // Positive control: calendar date se file ki gayi night out-only
    // correction (date = Out wali subah) bhi approve ho, Out usi
    // subah bane, agle din nahi.
    public function test_night_out_only_correction_on_calendar_date(): void {
        $guard = $this->emp('7002','Guard',true,$this->nightShift());
        $this->punch($guard,'2026-12-13 20:05:00','in');
        $c = $this->correction($guard,'2026-12-14',null,'04:00');
        $this->actingAs($this->admin)->post(route('punch-corrections.approve',$c))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendance_punches',['employee_id'=>'7002','punch_type'=>'out','punch_time'=>'2026-12-14 04:00:00']);
        $this->assertDatabaseCount('attendance_punches',2);
    }

    // Positive control: confirm ke saath approved leave wali date
    // par holiday add ho jati hai.
    public function test_adding_holiday_on_approved_leave_with_confirm(): void {
        $e = $this->emp('7002','Staff',true);
        $leave = Leave::create(['employee_id'=>$e->id,'type'=>'casual','from_date'=>'2026-12-16','to_date'=>'2026-12-18','reason'=>'x']);
        $leave->status='approved'; $leave->save();
        $this->actingAs($this->admin)->post(route('holidays.store'),['date'=>'2026-12-17','name'=>'New Holiday','confirm_create'=>'1'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('holidays',1);
    }
}
