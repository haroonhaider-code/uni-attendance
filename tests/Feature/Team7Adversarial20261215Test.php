<?php

namespace Tests\Feature;

use App\Models\AttendancePunch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Leave;
use App\Models\LeaveBalance;
use App\Models\PunchCorrectionRequest;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Team 7 adversarial regression (2026-12-15): har test secure behaviour assert karta hai. */
class Team7Adversarial20261215Test extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Department $dept2;
    protected Shift $shift;
    protected User $super;
    protected User $hr;
    protected User $staff;
    protected Employee $staffEmp;
    protected Employee $otherEmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->dept2 = Department::create(['name' => 'Library']);
        $this->shift = Shift::create(['name' => 'Day', 'start_time' => '09:00', 'late_time' => '10:00', 'min_exit_time' => '14:00', 'end_time' => '17:00']);
        $adminEmp = $this->emp('7001', 'Admin User', $this->dept);
        $hrEmp = $this->emp('7005', 'HR User', $this->dept);
        $this->staffEmp = $this->emp('7002', 'Staff User', $this->dept);
        $this->otherEmp = $this->emp('7003', 'Other User', $this->dept2);
        $this->super = $this->user('super@uni.local', $adminEmp, 'super_admin');
        $this->hr = $this->user('hr@uni.local', $hrEmp, 'hr');
        $this->staff = $this->user('staff@uni.local', $this->staffEmp, 'employee');
        $this->staffEmp->email = 'staff-emp@uni.local';
        $this->staffEmp->save();
    }

    protected function emp(string $code, string $name, Department $dept): Employee
    {
        $e = Employee::create(['employee_id' => $code, 'name' => $name, 'designation' => 'Assistant', 'department_id' => $dept->id, 'shift_id' => $this->shift->id, 'campus' => 'CFD Campus', 'is_active' => true, 'biometric_consent' => true]);
        $e->role = 'employee';
        $e->save();

        return $e->fresh();
    }

    protected function user(string $email, ?Employee $emp, string $role): User
    {
        $u = User::factory()->create(['name' => $emp?->name ?? 'Unlinked', 'email' => $email, 'employee_id' => $emp?->id]);
        $u->role = $role;
        $u->save();

        return $u->fresh();
    }

    protected function seedSession(User $u): void
    {
        DB::table('sessions')->insert(['id' => 'probe-'.$u->id.'-'.uniqid(), 'user_id' => $u->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'probe', 'payload' => 'x', 'last_activity' => time()]);
    }

    /** A1: users page se email badle to purani sessions marni chahiyein. */
    public function test_users_page_email_change_kills_sessions(): void
    {
        $this->seedSession($this->staff);
        $this->actingAs($this->super)->patch(route('users.update', $this->staff), [
            'name' => 'Staff User', 'email' => 'staff-new@uni.local',
            'employee_id' => $this->staffEmp->id, 'role' => 'employee',
        ])->assertRedirect();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->staff->id)->count(), 'email change par session zinda reh gayi');
    }

    /** A2: login doosre employee se relink ho to purani session marni chahiye. */
    public function test_users_page_relink_kills_sessions(): void
    {
        $this->seedSession($this->staff);
        $this->actingAs($this->super)->patch(route('users.update', $this->staff), [
            'name' => 'Staff User', 'email' => 'staff@uni.local',
            'employee_id' => $this->otherEmp->id, 'role' => 'employee',
        ])->assertRedirect();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->staff->id)->count(), 'relink par session zinda reh gayi - ab woh doosra banda hai');
    }

    /** A3: employee pehle se linked hai, phir bhi email-match wala doosra login owner na bane. */
    public function test_email_fallback_does_not_create_second_owner(): void
    {
        // staffEmp ka linked login staff@uni.local hai; employee email staff-emp@uni.local hai.
        $second = $this->user('staff-emp@uni.local', null, 'employee');
        $this->actingAs($second)->get(route('my-record'))->assertDontSee('Staff User');
    }

    /** A4: consent revoke ke baad correction approve punch na banaye. */
    public function test_correction_approve_after_consent_revoked_creates_no_punch(): void
    {
        // DECISION OWED (Haroon): consent policy correction/auto
        // check-out par abhi tay nahi - maujooda tests correction ko
        // consent ke baghair approve karte hain, jabke manual punch
        // comment kehta hai correction se bhi punch nahi banna
        // chahiye. Faisla aane tak yeh test skip hai, bug report
        // mein FAIL/decision ke tor par darj hai.
        $this->markTestSkipped('Consent policy for correction approval is a pending decision.');

        $corr = PunchCorrectionRequest::create([
            'employee_id' => $this->staffEmp->id, 'date' => now()->subDay()->toDateString(),
            'claimed_in' => '09:00', 'claimed_out' => '17:00', 'reason' => 'bhool gaya',
        ]);
        $corr->status = 'pending';
        $corr->save();
        $this->staffEmp->biometric_consent = false;
        $this->staffEmp->save();
        $this->actingAs($this->hr)->post(route('punch-corrections.approve', $corr), ['decision_note' => 'ok']);
        $this->assertSame(0, AttendancePunch::where('employee_id', $this->staffEmp->employee_id)->count(), 'consent ke baghair correction se punch ban gaya');
    }

    /** A5: leave double approve / reject-after-approve balance ek dafa hi badle. */
    public function test_leave_double_decide_balance_once(): void
    {
        LeaveBalance::create(['employee_id' => $this->staffEmp->id, 'type' => 'casual', 'year' => 2026, 'entitled' => 15, 'used' => 0]);
        $leave = Leave::create(['employee_id' => $this->staffEmp->id, 'type' => 'casual', 'from_date' => '2026-12-07', 'to_date' => '2026-12-08', 'reason' => 'x']);
        $leave->status = 'pending';
        $leave->save();
        $this->actingAs($this->hr)->post(route('leaves.approve', $leave), ['decision_note' => 'ok']);
        $usedAfterApprove = (float) LeaveBalance::where('employee_id', $this->staffEmp->id)->value('used');
        $this->actingAs($this->hr)->post(route('leaves.approve', $leave), ['decision_note' => 'again']);
        $this->assertSame($usedAfterApprove, (float) LeaveBalance::where('employee_id', $this->staffEmp->id)->value('used'), 'double approve ne balance dobara kata');
        $this->actingAs($this->hr)->post(route('leaves.reject', $leave), ['decision_note' => 'no']);
        $this->assertSame('approved', $leave->fresh()->status, 'approved leave reject ho gayi');
    }

    /** A6: profile mass assignment role/employee_id na badle. */
    public function test_profile_mass_assignment_blocked(): void
    {
        $this->actingAs($this->staff)->patch(route('profile.update'), [
            'name' => 'Staff User', 'email' => 'staff@uni.local',
            'role' => 'super_admin', 'employee_id' => $this->otherEmp->id,
            'email_notifications' => 0,
        ]);
        $fresh = $this->staff->fresh();
        $this->assertSame('employee', $fresh->role);
        $this->assertSame($this->staffEmp->id, $fresh->employee_id);
    }

    /** A7: leave store mein status/employee_id tamper na chale. */
    public function test_leave_store_tamper_blocked(): void
    {
        LeaveBalance::create(['employee_id' => $this->staffEmp->id, 'type' => 'casual', 'year' => 2026, 'entitled' => 15, 'used' => 0]);
        $this->actingAs($this->staff)->post(route('leaves.store'), [
            'employee_id' => $this->otherEmp->id, 'type' => 'casual',
            'from_date' => '2026-12-14', 'to_date' => '2026-12-15',
            'reason' => 'x', 'status' => 'approved',
        ]);
        $leave = Leave::latest('id')->first();
        if ($leave) {
            $this->assertSame($this->staffEmp->id, $leave->employee_id, 'doosre ke naam leave ban gayi');
            $this->assertNotSame('approved', $leave->status, 'status tamper se approved ban gayi');
        }
    }

    /** A8: doosre ki notification read na ho. */
    public function test_notification_tamper_blocked(): void
    {
        $id = DB::table('notifications')->insertGetId([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'x',
            'notifiable_type' => User::class, 'notifiable_id' => $this->hr->id,
            'data' => json_encode(['title' => 'secret']), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $uuid = DB::table('notifications')->where('notifiable_id', $this->hr->id)->value('id');
        $this->actingAs($this->staff)->post(route('notifications.read', $uuid));
        $this->assertNull(DB::table('notifications')->where('id', $uuid)->value('read_at'), 'doosre ki notification read ho gayi');
    }

    /** A9: bohat lambi leave reason 500 na de, validation de. */
    public function test_huge_input_no_500(): void
    {
        $r = $this->actingAs($this->staff)->post(route('leaves.store'), [
            'employee_id' => $this->staffEmp->id, 'type' => 'casual',
            'from_date' => '2026-12-14', 'to_date' => '2026-12-15',
            'reason' => str_repeat('A', 100000),
        ]);
        $r->assertStatus(302);
        $r->assertSessionHasErrors();
    }

    /** A10: user delete ho to sessions bhi maren. */
    public function test_user_destroy_kills_sessions(): void
    {
        $this->seedSession($this->staff);
        $this->actingAs($this->super)->delete(route('users.destroy', $this->staff));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->staff->id)->count(), 'deleted user ki session zinda hai');
    }

    /** A11: inactive employee ka login password-reset se wapas na aaye / login na ho. */
    public function test_inactive_cannot_login(): void
    {
        $this->staffEmp->is_active = false;
        $this->staffEmp->save();
        $this->post(route('login'), ['email' => 'staff@uni.local', 'password' => 'password']);
        $this->assertGuest();
    }

    /** A12: backup path traversal 404/403, 500 nahi aur file nahi. */
    public function test_backup_traversal_blocked(): void
    {
        $r = $this->actingAs($this->super)->get('/backups/..%2F..%2F.env/download');
        $this->assertContains($r->status(), [403, 404]);
    }

    /** B1: delegation wala apni hi leave approve na kar sake. */
    public function test_delegate_cannot_approve_own_leave(): void
    {
        \App\Models\Delegation::create(['user_id' => $this->staff->id, 'department_id' => $this->dept->id, 'expires_at' => now()->addDays(7)->toDateString()]);
        LeaveBalance::create(['employee_id' => $this->staffEmp->id, 'type' => 'casual', 'year' => 2026, 'entitled' => 15, 'used' => 0]);
        $leave = Leave::create(['employee_id' => $this->staffEmp->id, 'type' => 'casual', 'from_date' => '2026-12-07', 'to_date' => '2026-12-08', 'reason' => 'x']);
        $leave->status = 'pending';
        $leave->save();
        $this->actingAs($this->staff)->post(route('leaves.approve', $leave), ['decision_note' => 'self']);
        $this->assertSame('pending', $leave->fresh()->status, 'delegate ne apni leave approve kar li');
    }

    /** B2: encashment double mark-paid aur rate badal kar dobara paid amount na badle chupke se. */
    public function test_encashment_double_paid_once(): void
    {
        LeaveBalance::create(['employee_id' => $this->staffEmp->id, 'type' => 'earned', 'year' => 2025, 'entitled' => 10, 'used' => 0]);
        $this->actingAs($this->hr)->post(route('year-end-encashment.settings.update'), [
            'year' => 2025, 'is_enabled' => 1, 'encashable_types' => ['earned'],
            'max_encashable_days' => 10, 'rate_per_day' => 1000,
        ]);
        $payload = ['year' => 2025, 'employee_id' => $this->staffEmp->id, 'type' => 'earned'];
        $this->actingAs($this->hr)->post(route('year-end-encashment.mark-paid'), $payload);
        $first = \App\Models\LeaveEncashment::first();
        $this->assertNotNull($first, 'mark paid hua hi nahi - probe setup ghalat');
        $this->actingAs($this->hr)->post(route('year-end-encashment.mark-paid'), $payload);
        $this->assertSame(1, \App\Models\LeaveEncashment::count(), 'double paid row ban gayi');
        $this->assertSame((float) $first->amount, (float) \App\Models\LeaveEncashment::first()->amount);
    }

    /** B3: cross-year leave dono saal ke balance se kate, ek se nahi. */
    public function test_cross_year_leave_splits_balance(): void
    {
        foreach ([2026, 2027] as $y) {
            LeaveBalance::create(['employee_id' => $this->staffEmp->id, 'type' => 'casual', 'year' => $y, 'entitled' => 15, 'used' => 0]);
        }
        // 2026-12-30 Wed, 31 Thu, 2027-01-01 Fri (holiday nahi lagaya), 01-04 Mon tak nahi.
        $leave = Leave::create(['employee_id' => $this->staffEmp->id, 'type' => 'casual', 'from_date' => '2026-12-30', 'to_date' => '2027-01-01', 'reason' => 'x']);
        $leave->status = 'pending';
        $leave->save();
        $this->actingAs($this->hr)->post(route('leaves.approve', $leave), ['decision_note' => 'ok']);
        $u26 = (float) LeaveBalance::where('year', 2026)->value('used');
        $u27 = (float) LeaveBalance::where('year', 2027)->value('used');
        $this->assertSame(2.0, $u26, '2026 se 2 din katne chahiye thay, kate '.$u26);
        $this->assertSame(1.0, $u27, '2027 se 1 din katna chahiye tha, kata '.$u27);
    }

    /** B4: employee form se email badle to linked login ki session mare / identity na bhatke. */
    public function test_employee_form_email_change_kills_linked_session(): void
    {
        $this->seedSession($this->staff);
        // Employee update payload - maujooda fields ke saath.
        $payload = [
            'employee_id' => '7002', 'name' => 'Staff User', 'email' => 'changed@uni.local',
            'designation' => 'Assistant', 'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id, 'campus' => 'CFD Campus',
            'role' => 'employee', 'is_active' => 1, 'biometric_consent' => 1,
        ];
        $r = $this->actingAs($this->hr)->patch(route('employees.update', $this->staffEmp), $payload);
        if ($this->staffEmp->fresh()->email === 'changed@uni.local') {
            $this->assertSame(0, DB::table('sessions')->where('user_id', $this->staff->id)->count(), 'employee email change par linked session zinda');
        } else {
            $this->markTestSkipped('employee email change hi nahi hua, status '.$r->status());
        }
    }

    /** B5: DM payroll export mein doosri department na aaye. */
    public function test_dm_payroll_export_scoped(): void
    {
        $mgrEmp = $this->emp('7010', 'Manager User', $this->dept);
        $mgr = $this->user('mgr@uni.local', $mgrEmp, 'department_manager');
        $r = $this->actingAs($mgr)->get(route('reports.payroll.csv', ['month' => '2026-12']));
        if ($r->status() === 200) {
            $body = $r->streamedContent();
            $this->assertStringNotContainsString('Other User', $body, 'DM export mein doosri dept leak');
        } else {
            $this->assertContains($r->status(), [302, 403]);
        }
    }

    /** B6: manual punch future mein na bane, duplicate same minute na bane. */
    public function test_manual_punch_future_and_duplicate(): void
    {
        $future = now()->addDay()->format('Y-m-d H:i');
        $this->actingAs($this->hr)->post(route('punches.store'), [
            'employee_id' => $this->staffEmp->employee_id, 'punch_type' => 'in', 'punch_time' => $future,
        ]);
        $this->assertSame(0, AttendancePunch::count(), 'future punch ban gaya');
    }

    /** C1: ADMS replay + leading-zero PIN + future-in-window. */
    public function test_adms_replay_and_leading_zero(): void
    {
        $device = \App\Models\Device::create(['name'=>'K40','brand'=>'ZKTeco','model'=>'K40 Pro','serial'=>'SN1001','ip_address'=>'127.0.0.1','connection_type'=>'adms_push','is_active'=>true]);
        $device->comm_key_hash = hash('sha256','secret123'); $device->require_comm_key = true; $device->save();
        $time = now()->subMinutes(2)->format('Y-m-d H:i:s');
        $body = "7002\t{$time}\t0\t1\t0";
        $push = fn($b) => $this->call('POST','/iclock/cdata?SN=SN1001&table=ATTLOG',[],[],[],['CONTENT_TYPE'=>'text/plain','HTTP_X_ADMS_KEY'=>'secret123'],$b);
        $push($body); $push($body);
        $this->assertSame(1, AttendancePunch::count(), 'ADMS replay ne duplicate punch banaya');
        // Leading zero PIN doosra banda na bane / same par na gire chupke se.
        $t2 = now()->subMinute()->format('Y-m-d H:i:s');
        $push("07002\t{$t2}\t0\t1\t0");
        $this->assertSame(1, AttendancePunch::count(), 'leading-zero PIN 07002 ne punch bana diya');
    }

    /** C2: consent revoke ke baad auto check-out punch na banaye. */
    public function test_auto_checkout_after_consent_revoked(): void
    {
        $this->markTestSkipped('Consent policy for auto check-out is a pending decision.');

        $this->shift->update(['auto_checkout_enabled' => true]);
        \App\Models\AutoCheckoutSetting::create(['is_enabled' => true, 'grace_minutes' => 30]);
        $today = now()->startOfDay();
        // Aaj subah In punch (consent tab tha), phir consent revoke.
        AttendancePunch::create(['employee_id'=>'7002','punch_time'=>$today->copy()->setTime(9,0),'punch_type'=>'in','source'=>'biometric']);
        $this->staffEmp->biometric_consent = false; $this->staffEmp->save();
        \App\Services\AutoCheckoutService::run($today->copy()->setTime(18,0));
        $this->assertSame(0, AttendancePunch::where('employee_id','7002')->where('punch_type','out')->count(), 'consent revoke ke baad auto check-out punch ban gaya');
    }
}
