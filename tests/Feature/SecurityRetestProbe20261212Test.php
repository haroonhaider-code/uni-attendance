<?php
namespace Tests\Feature;
use App\Models\Department; use App\Models\Employee; use App\Models\Shift; use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase; use Illuminate\Support\Facades\DB; use Tests\TestCase;
class SecurityRetestProbe20261212Test extends TestCase {
 use RefreshDatabase;
 protected $dept,$shift,$super,$staffEmp,$staff;
 protected function setUp(): void { parent::setUp();
  $this->dept=Department::create(['name'=>'Labs']);
  $this->shift=Shift::create(['name'=>'S','start_time'=>'09:00','late_time'=>'10:00','min_exit_time'=>'14:00','end_time'=>'17:00']);
  $mk=function($code,$name,$role){ $e=Employee::create(['employee_id'=>$code,'name'=>$name,'designation'=>'A','department_id'=>$this->dept->id,'shift_id'=>$this->shift->id,'campus'=>'CFD','is_active'=>true]); $e->role=$role; $e->save(); return $e->fresh(); };
  $superEmp=$mk('7007','Super','super_admin'); $this->staffEmp=$mk('7002','Staff','hr');
  $u=function($email,$emp,$role){ $x=User::factory()->create(['name'=>$emp->name,'email'=>$email,'employee_id'=>$emp->id]); $x->role=$role; $x->save(); return $x->fresh(); };
  $this->super=$u('super@uni.local',$superEmp,'super_admin'); $this->staff=$u('staff@uni.local',$this->staffEmp,'hr');
 }
 public function test_employee_form_role_demote_kills_sessions(): void {
  DB::table('sessions')->insert(['id'=>'stolen1','user_id'=>$this->staff->id,'ip_address'=>'203.0.113.9','user_agent'=>'x','payload'=>'{}','last_activity'=>now()->timestamp]);
  $r=$this->actingAs($this->super)->put(route('employees.update',$this->staffEmp),[
   'name'=>'Staff','employee_id'=>'7002','designation'=>'A','department_id'=>$this->dept->id,'shift_id'=>$this->shift->id,
   'role'=>'employee','is_active'=>1,'email'=>'staff@uni.local']);
  $r->assertRedirect();
  $this->assertSame('employee',$this->staff->fresh()->role);
  $this->assertSame(0,DB::table('sessions')->where('user_id',$this->staff->id)->count(),'sessions survive employee-form role demote');
 }
 public function test_login_throttle_is_per_account_not_shared_ip(): void {
  for($i=0;$i<5;$i++){ $this->post('/login',['email'=>'staff@uni.local','password'=>'WrongPass123']); }
  $r=$this->post('/login',['email'=>'super@uni.local','password'=>'WrongPass123']);
  $this->assertNotSame(429,$r->status(),'other account blocked by shared IP bucket');
  $r2=$this->post('/login',['email'=>'staff@uni.local','password'=>'WrongPass123']);
  $this->assertSame(429,$r2->status(),'same account not throttled after 5');
 }
 public function test_confirm_password_throttled_per_user(): void {
  $statuses=[];
  for($i=0;$i<12;$i++){ $statuses[]=$this->actingAs($this->staff)->post('/confirm-password',['password'=>'WrongPass123'])->status(); }
  $this->assertContains(429,$statuses);
 }
}
