<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Group G - red-team baaqi items (2026-12-09):
 *
 * - R12: "Backup queued" jhoota waada - key unset ho to run refuse,
 *   page par queue ki asal halat aur aakhri backup ka nateeja.
 * - R16: remember-me cookie 400 din se 30 din.
 * - R17: crafted filenames par 500 ki jagah 404 (backup download
 *   aur profile photo, dono).
 * - R19: IT ko backup ke asal naam nahi dikhte, sirf masked naam.
 * - R22: foreign Origin wali state-changing request 403, sirf jab
 *   Origin/Referer bheja gaya ho; /iclock/* exempt hai.
 *
 * R7 sirf docs hai (DEPLOY.md) - is file mein us ka test nahi.
 * R20/R21 par koi behaviour change nahi - noted only.
 * R18 is scope mein nahi (doosri team ka dotfiles block).
 */
class GroupGRedTeamTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected User $adminUser;
    protected User $itUser;
    protected User $staffUser;
    protected Employee $staffEmployee;
    protected string $photoPath = 'profile-photos/test-7002.jpg';

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');
        $itEmployee = $this->makeEmployee('7003', 'IT User');

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->itUser = $this->makeUser('it@uni.local', $itEmployee, 'it');
        $this->staffUser = $this->makeUser('staff@uni.local', $this->staffEmployee, 'employee');

        // Merge fix (Group D Q8 ke baad): photo ab private disk (local)
        // par hai, public disk par nahi - is liye fake local disk par
        // rakhni hai. Yeh sirf test setup hai, R17 ka matlab nahi badla.
        Storage::fake('local');
        Storage::disk('local')->put($this->photoPath, 'fake-jpg-bytes');
        $this->staffEmployee->photo_path = $this->photoPath;
        $this->staffEmployee->save();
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

    protected function makeUser(string $email, ?Employee $employee, string $role): User
    {
        $user = User::factory()->create([
            'name' => $employee ? $employee->name : ucfirst(explode('@', $email)[0]),
            'email' => $email,
            'employee_id' => $employee?->id,
        ]);
        $user->role = $role;
        $user->save();

        return $user->fresh();
    }

    /** R12: key unset ho to run refuse - koi job queue nahi, koi file nahi. */
    public function test_r12_run_refused_when_encryption_key_unset(): void
    {
        config(['app.backup_encryption_key' => null]);

        $before = glob($this->backupDir().DIRECTORY_SEPARATOR.'backup-*') ?: [];

        $response = $this->actingAs($this->adminUser)
            ->post(route('backups.run'));

        $response->assertRedirect(route('backups.index'));
        $response->assertSessionHasErrors('backup');
        $this->assertStringContainsString(
            'BACKUP_ENCRYPTION_KEY',
            (string) session('errors')->get('backup')[0]
        );

        $after = glob($this->backupDir().DIRECTORY_SEPARATOR.'backup-*') ?: [];
        $this->assertSame($before, $after, 'Key ke baghair koi backup file nahi banni chahiye.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'backup.failed']);
    }

    /** R12: key unset ho to page par OFF banner aur run button disabled. */
    public function test_r12_page_shows_off_banner_when_key_unset(): void
    {
        config(['app.backup_encryption_key' => null]);

        $this->actingAs($this->adminUser)
            ->get(route('backups.index'))
            ->assertOk()
            ->assertSee('Backups are OFF', false)
            ->assertSee('disabled', false);
    }

    /** R12: backup banne ke baad page par queue status aur last backup dikhe. */
    public function test_r12_page_shows_queue_status_and_last_backup(): void
    {
        $this->assertSame(0, Artisan::call('backup:database'));

        $this->actingAs($this->adminUser)
            ->get(route('backups.index'))
            ->assertOk()
            ->assertSee('Queue: sync', false)
            ->assertSee('Last backup: completed', false);
    }

    /** R12: database queue mein 10 minute se zyada wait karta job warning dikhaye. */
    public function test_r12_stale_queued_job_warning_shown(): void
    {
        config(['queue.default' => 'database']);

        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => json_encode(['command' => 'backup:database', 'displayName' => 'backup:database']),
            'attempts' => 0,
            'available_at' => now()->subMinutes(30)->timestamp,
            'created_at' => now()->subMinutes(30)->timestamp,
        ]);

        $this->actingAs($this->adminUser)
            ->get(route('backups.index'))
            ->assertOk()
            ->assertSee('Queue: database', false)
            ->assertSee('1 backup job(s) waiting', false)
            ->assertSee('queue worker may be down', false);
    }

    /** R16: remember-me cookie 30 din mein expire ho, 400 din mein nahi. */
    public function test_r16_remember_me_cookie_expires_in_30_days(): void
    {
        $response = $this->post('/login', [
            'email' => 'admin@uni.local',
            'password' => 'password',
            'remember' => 'on',
        ]);

        $response->assertRedirect(route('dashboard'));

        $recallerName = 'remember_web_'.sha1(SessionGuard::class);
        $cookie = null;
        foreach ($response->baseResponse->headers->getCookies() as $c) {
            if ($c->getName() === $recallerName) {
                $cookie = $c;
            }
        }
        $this->assertNotNull($cookie, 'Remember-me cookie set honi chahiye.');

        $expiresInDays = ($cookie->getExpiresTime() - time()) / 86400;
        $this->assertGreaterThan(29, $expiresInDays, 'Cookie 29 din se pehle expire nahi honi chahiye.');
        $this->assertLessThan(31, $expiresInDays, 'Cookie 31 din se zyada nahi rehni chahiye (pehle 400 din thi).');
    }

    /** R17: backup download par crafted filenames 404, kabhi 500 nahi. */
    public function test_r17_backup_download_crafted_filenames_return_404(): void
    {
        $this->actingAs($this->adminUser)
            ->get('/backups/..%5c..%5c.env/download')
            ->assertNotFound();
        $this->actingAs($this->adminUser)
            ->get('/backups/evil%00.jpg/download')
            ->assertNotFound();
        $this->actingAs($this->adminUser)
            ->get('/backups/..%2f..%2f.env/download')
            ->assertNotFound();
    }

    /** R17: asli backup download ab bhi kaam kare. */
    public function test_r17_legitimate_backup_download_still_works(): void
    {
        $name = 'backup-2026-12-09-000000-test1234.sqlite.enc';
        file_put_contents($this->backupDir().DIRECTORY_SEPARATOR.$name, 'fake-backup-bytes');

        $this->actingAs($this->adminUser)
            ->get(route('backups.download', ['file' => $name]))
            ->assertOk();
    }

    /** R17: profile photo par crafted filenames 404, kabhi 500 nahi. */
    public function test_r17_profile_photo_crafted_filenames_return_404(): void
    {
        $this->actingAs($this->staffUser)
            ->get('/profile-photos/profile-photos/test-7002.jpg%00.jpg')
            ->assertNotFound();
        $this->actingAs($this->staffUser)
            ->get('/profile-photos/profile-photos/..%5c..%5c.env')
            ->assertNotFound();
        $this->actingAs($this->staffUser)
            ->get('/profile-photos/profile-photos/%2e%2e%2f.env')
            ->assertNotFound();
    }

    /** R17: asli profile photo ab bhi kaam kare. */
    public function test_r17_legitimate_profile_photo_still_works(): void
    {
        $this->actingAs($this->staffUser)
            ->get(route('profile-photos.show', ['path' => $this->photoPath]))
            ->assertOk();
    }

    /** R19: IT ko backup ke asal naam nahi dikhte, sirf masked naam. */
    public function test_r19_it_sees_masked_backup_names(): void
    {
        $name = 'backup-2026-12-09-012150-964420-3m547C.sqlite.enc';
        file_put_contents($this->backupDir().DIRECTORY_SEPARATOR.$name, 'fake-backup-bytes');

        $this->actingAs($this->itUser)
            ->get(route('backups.index'))
            ->assertOk()
            ->assertDontSee($name, false)
            ->assertDontSee('964420-3m547C', false)
            ->assertSee('backup-........', false);

        // Admin ko asal naam ab bhi dikhta hai.
        $this->actingAs($this->adminUser)
            ->get(route('backups.index'))
            ->assertOk()
            ->assertSee($name, false);
    }

    /** R22: foreign Origin wali state-changing request 403. */
    public function test_r22_foreign_origin_state_changing_request_refused(): void
    {
        $this->actingAs($this->adminUser)
            ->withHeaders(['Origin' => 'https://evil.example'])
            ->post(route('backups.run'))
            ->assertForbidden();
    }

    /** R22: same-origin Origin wali request chalti hai. */
    public function test_r22_same_origin_state_changing_request_allowed(): void
    {
        $this->actingAs($this->adminUser)
            ->withHeaders(['Origin' => 'http://localhost'])
            ->post(route('backups.run'))
            ->assertRedirect(route('backups.index'));
    }

    /** R22: bina Origin/Referer wali request (curl, device) nahi rokti. */
    public function test_r22_request_without_origin_header_allowed(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('backups.run'))
            ->assertRedirect(route('backups.index'));
    }

    /** R22: /iclock/* exempt hai - device Origin nahi bhejta. */
    public function test_r22_iclock_exempt_from_origin_check(): void
    {
        // post() data array leta hai - raw ADMS body ke liye call()
        // istemal hota hai (server headers + raw content).
        $response = $this->call('POST', '/iclock/cdata?SN=UNKNOWN-1&table=ATTLOG', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil.example',
            'CONTENT_TYPE' => 'text/plain',
        ], "7044\t2026-12-09 01:23:51\t0\t1");

        $this->assertNotSame(403, $response->getStatusCode(), 'ADMS push Origin ki wajah se 403 nahi honi chahiye.');
    }
}
