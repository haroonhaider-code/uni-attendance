<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Leave;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Team 6 Reliability/Performance (2026-12-12), remote main ebae8b8 par
 * naapa gaya: 500 employees par admin dashboard 4.5 second aur punches
 * page 63 queries deta tha. Wajah query count NAHI thi, PHP ke andar
 * har employee par poori list scan (contains/firstWhere/in_array) aur
 * punches page par har row ki alag department query thi.
 *
 * Yeh tests unhi cheezon ko band karte hain: dashboard ke counts wahi
 * rehne chahiye, punches page par per-row department query NAHI aani
 * chahiye, fresh install par key:generate chalna chahiye, doosra
 * restore lock ke hote hue refuse hona chahiye, aur queue/Redis/DB
 * timeouts apni hadd par rehne chahiye.
 *
 * Run: php artisan test --filter=ReliabilityPerformanceTest
 * (phpunit.xml wali SQLite in-memory database, asal database NAHI.)
 */
class ReliabilityPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Day Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
            // Koi off day NAHI, taake test haftay ke kisi bhi din chale.
            'off_days' => [],
        ]);
        $this->admin = User::factory()->create(['email' => 'admin@uni.local']);
        $this->admin->role = 'super_admin';
        $this->admin->save();
        $this->admin = $this->admin->fresh();
    }

    /** Bulk employees + aaj ke punches, seedha table mein (tez seed). */
    protected function seedEmployees(int $total, int $presentToday): void
    {
        $now = now()->toDateTimeString();
        $emps = [];
        $punches = [];
        for ($n = 1; $n <= $total; $n++) {
            $code = 'E'.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
            $emps[] = [
                'employee_id' => $code, 'name' => 'Emp '.$n, 'designation' => 'Assistant',
                'email' => 'emp'.$n.'@uni.local', 'department_id' => $this->dept->id,
                'shift_id' => $this->shift->id, 'campus' => 'CFD Campus', 'role' => 'employee',
                'is_active' => 1, 'biometric_consent' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ];
            if ($n <= $presentToday) {
                $punches[] = ['device_serial' => null, 'employee_id' => $code,
                    'punch_time' => now()->setTime(9, 5)->toDateTimeString(),
                    'punch_type' => 'in', 'source' => 'biometric',
                    'created_at' => $now, 'updated_at' => $now];
                $punches[] = ['device_serial' => null, 'employee_id' => $code,
                    'punch_time' => now()->subDay()->setTime(9, 5)->toDateTimeString(),
                    'punch_type' => 'in', 'source' => 'biometric',
                    'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('employees')->insert($emps);
        foreach (array_chunk($punches, 500) as $chunk) {
            DB::table('attendance_punches')->insert($chunk);
        }
    }

    public function test_punches_page_does_not_query_department_per_row(): void
    {
        $this->seedEmployees(30, 30);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->actingAs($this->admin)->get('/punches');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk();
        // Per-row lazy load wali shakal: departments id = ? limit 1.
        // Eager load is ki jagah ek in (...) query chalata hai.
        $perRow = collect($queries)->filter(
            fn ($q) => str_contains($q['query'], 'from "departments" where "departments"."id" =')
        )->count();
        $this->assertSame(0, $perRow, 'Punches page par har row ki alag department query NAHI aani chahiye.');
    }

    public function test_admin_dashboard_counts_stay_correct_at_scale(): void
    {
        // 30 employees, 20 present aaj, 1 approved leave par, 9 absent.
        $this->seedEmployees(30, 20);
        $onLeave = DB::table('employees')->where('employee_id', 'E000021')->value('id');
        $leave = Leave::create([
            'employee_id' => $onLeave, 'type' => 'casual',
            'from_date' => now()->toDateString(), 'to_date' => now()->toDateString(),
            'reason' => 'Kaam hai.', 'half_day' => false,
        ]);
        $leave->status = 'approved';
        $leave->save();

        $response = $this->actingAs($this->admin)->get('/dashboard');
        $response->assertOk();

        $stats = $response->viewData('todayStats');
        $this->assertSame(20, $stats['present']);
        $this->assertSame(1, $stats['on_leave']);
        $this->assertSame(9, $stats['absent']);
        $this->assertSame(30, $stats['total_active']);
        $this->assertCount(9, $response->viewData('noPunchToday'));

        // 7 din wala chart: aaj 20 in, kal 20 in, kul 40.
        $week = $response->viewData('weekByDate');
        $this->assertSame(40, collect($week)->sum('total'));
        $this->assertSame(20, $week[now()->toDateString()]['in']);
        $this->assertSame(20, $week[now()->subDay()->toDateString()]['in']);
    }

    public function test_key_generate_works_when_app_key_is_empty(): void
    {
        // Fresh install ki asal halat: APP_KEY khaali, session encrypt on.
        // Pehle boot par guard banana encrypter maangta tha aur
        // key:generate khud gir jata tha.
        $envFile = base_path('.env.testing');
        $backup = is_file($envFile) ? (string) file_get_contents($envFile) : null;
        file_put_contents($envFile, implode("\n", [
            'APP_NAME=Test', 'APP_ENV=testing', 'APP_KEY=', 'APP_DEBUG=true',
            'SESSION_DRIVER=array', 'SESSION_ENCRYPT=true', 'CACHE_STORE=array',
            'DB_CONNECTION=sqlite', 'DB_DATABASE=:memory:', '',
        ]));
        try {
            $process = new Process([PHP_BINARY, base_path('artisan'), 'key:generate', '--show', '--env=testing'], base_path());
            $process->setTimeout(60);
            $process->run();
            $this->assertTrue($process->isSuccessful(), 'key:generate khaali APP_KEY ke saath chalna chahiye: '.$process->getErrorOutput());
            $this->assertStringStartsWith('base64:', trim($process->getOutput()));
        } finally {
            if ($backup === null) {
                @unlink($envFile);
            } else {
                file_put_contents($envFile, $backup);
            }
        }
    }

    public function test_second_restore_refuses_while_restore_lock_is_held(): void
    {
        $lock = Cache::lock('backup-or-restore-running', 3600);
        $this->assertTrue($lock->acquire());
        try {
            $code = Artisan::call('backup:restore', ['file' => 'backup-nonexistent.sqlite.enc', '--force' => true]);
            $this->assertSame(1, $code, 'Lock ke hote hue doosra restore FAIL hona chahiye.');
            $this->assertStringContainsString('Another restore is already running', Artisan::output());
        } finally {
            $lock->release();
        }
    }

    public function test_timeouts_are_bounded(): void
    {
        // Queue retry_after worker timeout (660) se bara, warna doosra
        // worker wahi lamba backup/restore job dobara utha leta.
        $this->assertGreaterThanOrEqual(720, (int) config('queue.connections.database.retry_after'));
        $this->assertGreaterThanOrEqual(720, (int) config('queue.connections.redis.retry_after'));
        $this->assertStringContainsString('--timeout=660', (string) file_get_contents(base_path('routes/console.php')));

        // Redis latke to request hamesha ke liye na ruke.
        $this->assertSame(2.0, (float) config('database.redis.default.timeout'));
        $this->assertSame(2.0, (float) config('database.redis.default.read_timeout'));
        $this->assertSame(2.0, (float) config('database.redis.cache.timeout'));
        $this->assertSame(2.0, (float) config('database.redis.cache.read_timeout'));

        // Cache wali pgsql connection par bhi connect timeout.
        $this->assertSame(5, config('database.connections.pgsql_cache.options.'.\PDO::ATTR_TIMEOUT));

        // SMTP timeout pehle se bandha hua hai, waisa hi rahe.
        $this->assertSame(10, (int) config('mail.mailers.smtp.timeout'));
    }

    public function test_schedule_logs_are_covered_by_logrotate_in_deploy_doc(): void
    {
        $deploy = (string) file_get_contents(base_path('DEPLOY.md'));
        $this->assertStringContainsString('storage/logs/schedule-*.log', $deploy);
        $this->assertStringContainsString('queue:work --sleep=3 --tries=3 --max-time=3600 --timeout=660', $deploy);
    }

    public function test_error_pages_render_branded_without_exception_details(): void
    {
        foreach (['403' => 'Access denied', '404' => 'Page not found', '419' => 'Session expired', '500' => 'Something went wrong'] as $code => $heading) {
            $html = view('errors.'.$code)->render();
            $this->assertStringContainsString($heading, $html);
            $this->assertStringContainsString('FAST NUCES', $html);
        }

        $response = $this->actingAs($this->admin)->get('/yeh-page-hai-hi-nahi');
        $response->assertNotFound();
        $response->assertSee('Page not found');
    }
}
