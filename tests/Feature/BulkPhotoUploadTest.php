<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Services\BulkPhotoService;
use App\Services\EmployeeCsvService;
use App\Services\ProfilePhotoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Bulk photo upload (Haroon, 2026-12-07): photos named by employee
 * ID (7044.jpg). Matching employee ho to photo foran attach hoti
 * hai, warna staged rehti hai, employee banne par khud lag jati hai.
 * Dobara upload purani photo REPLACE karta hai, duplicate kabhi nahi
 * banta. Photo na mile to save ya import kabhi fail nahi hota, skip
 * list mein ID + naam aata hai.
 *
 * Note: UploadedFile::fake()->image() yahan nahi chalta, VM PHP par
 * GD nahi hai. Is liye 1x1 JPEG bytes se bana hai (jaise
 * RouteGateCoverageTest::fakePhoto), aur wide PNG header se bana hai
 * (getimagesize sirf header padhta hai, pixels nahi).
 */
class BulkPhotoUploadTest extends TestCase
{
    use RefreshDatabase;

    protected Department $dept;
    protected Shift $shift;
    protected Employee $staffEmployee;
    protected Employee $photoLessEmployee;
    protected User $adminUser;
    protected User $hrUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->dept = Department::create(['name' => 'Computing Labs']);
        $this->shift = Shift::create([
            'name' => 'Faculty Shift',
            'start_time' => '09:00', 'late_time' => '10:00',
            'min_exit_time' => '14:00', 'end_time' => '17:00',
        ]);

        $adminEmployee = $this->makeEmployee('7001', 'Admin User');
        $this->staffEmployee = $this->makeEmployee('7002', 'Staff User');
        $this->photoLessEmployee = $this->makeEmployee('7003', 'No Photo User');

        $this->adminUser = $this->makeUser('admin@uni.local', $adminEmployee, 'admin');
        $this->hrUser = $this->makeUser('hr@uni.local', $this->staffEmployee, 'hr');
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

    /** Asli 1x1 JPEG, bytes se bana hua (GD ke baghair). */
    protected function fakeJpeg(string $name): UploadedFile
    {
        $jpeg1x1 = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AvwH/2Q==');

        return UploadedFile::fake()->createWithContent($name, $jpeg1x1);
    }

    /** Minimal PNG, sirf header (width 3000, height 100). */
    protected function fakeWidePng(string $name): UploadedFile
    {
        $png = hex2bin('89504e470d0a1a0a').pack('N', 13).'IHDR'
            .pack('N', 3000).pack('N', 100).chr(8).chr(2).chr(0).chr(0).chr(0)
            .pack('N', 0).pack('N', 0).'IEND'.pack('N', 0);

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    protected function storePayload(string $code, string $name, array $overrides = []): array
    {
        return array_merge([
            'employee_id' => $code,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@uni.local',
            'department_id' => $this->dept->id,
            'shift_id' => $this->shift->id,
            'role' => 'employee',
            'is_active' => true,
        ], $overrides);
    }

    protected function csv(array $rows): string
    {
        $lines = [implode(',', EmployeeCsvService::COLUMNS)];
        foreach ($rows as $row) {
            $values = [];
            foreach (EmployeeCsvService::COLUMNS as $column) {
                $value = (string) ($row[$column] ?? '');
                $values[] = str_contains($value, ',') ? '"'.str_replace('"', '""', $value).'"' : $value;
            }
            $lines[] = implode(',', $values);
        }

        return implode("\n", $lines)."\n";
    }

    protected function validRow(string $code, string $name, array $overrides = []): array
    {
        return array_merge([
            'employee_id' => $code,
            'name' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@uni.local',
            'designation' => 'Assistant',
            'department' => 'Computing Labs',
            'shift' => 'Faculty Shift',
            'role' => 'employee',
            'joining_date' => '2026-01-05',
            'date_of_birth' => '1995-03-10',
            'category' => 'Staff',
            'campus' => 'CFD Campus',
            'specialization' => '',
            'is_active' => 'yes',
        ], $overrides);
    }

    public function test_bulk_upload_attaches_existing_and_stages_unknown(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->post(route('employees.import.photos'), ['photos' => [
                $this->fakeJpeg('7002.jpg'),
                $this->fakeJpeg('7999.jpg'),
            ]]);

        $response->assertRedirect(route('employees.import'));
        $summary = session('photo_summary');
        $this->assertNotEmpty($summary);
        $this->assertSame([['employee_id' => '7002', 'name' => 'Staff User']], $summary['attached']);
        $this->assertSame([['employee_id' => '7999']], $summary['staged']);
        $this->assertSame([], $summary['invalid']);

        // Maujood employee ki photo foran lag gayi.
        $photoPath = $this->staffEmployee->fresh()->photo_path;
        $this->assertNotNull($photoPath);
        Storage::disk('public')->assertExists($photoPath);
        // Unknown ID ki file staged hai, public disk par nahi.
        $this->assertSame('staged-photos/7999.jpg', BulkPhotoService::stagedPath('7999'));
        Storage::disk('public')->assertMissing('staged-photos/7999.jpg');
    }

    public function test_invalid_files_are_rejected_with_summary(): void
    {
        // Security audit Q3 (2026-12-09): non-image aur 2 MB se
        // bari files ab route validation par hi ruk jati hain (neechay
        // wala test). Yahan sirf woh files hain jo route validation
        // se guzar jati hain, lekin service rokta hai: ghalat naam
        // aur 2000x2000 se bari dimensions. In ka summary banta hai,
        // poori upload fail nahi hoti.
        $response = $this->actingAs($this->adminUser)
            ->post(route('employees.import.photos'), ['photos' => [
                $this->fakeJpeg('bad name!.jpg'),
                $this->fakeWidePng('wide.png'),
            ]]);

        $response->assertRedirect(route('employees.import'));
        $summary = session('photo_summary');
        $this->assertSame([], $summary['attached']);
        $this->assertSame([], $summary['staged']);
        $this->assertCount(2, $summary['invalid']);
        $reasons = array_column($summary['invalid'], 'reason', 'file');
        $this->assertSame('Bad file name.', $reasons['bad name!.jpg']);
        $this->assertSame('Photo is larger than 2000x2000.', $reasons['wide.png']);
        $this->assertNull($this->staffEmployee->fresh()->photo_path);
    }

    public function test_non_image_and_oversize_files_are_rejected_by_validation(): void
    {
        // Security audit Q3 (2026-12-09): route validation
        // 'photos.*' => 'file|image|max:2048'. Non-image ya 2 MB
        // se bari file poori batch ko validation error deti hai,
        // service tak nahi pahunchtin, is liye koi summary nahi
        // banta aur koi photo attach nahi hoti.
        $jpeg = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/xAAUAQEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AvwH/2Q==');
        $response = $this->actingAs($this->adminUser)
            ->post(route('employees.import.photos'), ['photos' => [
                UploadedFile::fake()->createWithContent('notes.txt', 'hello'),
                $this->fakeJpeg('7002.jpg'),
                UploadedFile::fake()->createWithContent('big.jpg', str_repeat($jpeg, 8000)),
            ]]);

        $response->assertSessionHasErrors(['photos.0', 'photos.2']);
        $this->assertNull($this->staffEmployee->fresh()->photo_path);
    }

    public function test_employee_create_attaches_staged_photo(): void
    {
        // Pehle photo stage karo (employee abhi nahi hai).
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.photos'), ['photos' => [$this->fakeJpeg('7999.jpg')]]);
        $this->assertNotNull(BulkPhotoService::stagedPath('7999'));

        $this->actingAs($this->adminUser)
            ->post(route('employees.store'), $this->storePayload('7999', 'New Person'))
            ->assertRedirect(route('users.create', ['employee_id' => Employee::where('employee_id', '7999')->firstOrFail()->id]));

        $employee = Employee::where('employee_id', '7999')->firstOrFail();
        $this->assertNotNull($employee->photo_path);
        Storage::disk('public')->assertExists($employee->photo_path);
        $this->assertNull(BulkPhotoService::stagedPath('7999'));
        // Photo lag gayi, is liye skip list khaali hai.
        $this->assertFalse(session()->has('photo_skipped'));
    }

    public function test_employee_create_succeeds_without_photo_and_names_skipped(): void
    {
        $response = $this->actingAs($this->adminUser)
            ->post(route('employees.store'), $this->storePayload('7999', 'New Person'));

        $response->assertRedirect();
        $this->assertDatabaseHas('employees', ['employee_id' => '7999']);
        $response->assertSessionHas('photo_skipped', [
            ['employee_id' => '7999', 'name' => 'New Person'],
        ]);
    }

    public function test_late_upload_auto_attaches_to_skipped_employee(): void
    {
        // Pehle employee banao bina photo ke (skip list mein aaya).
        $this->actingAs($this->adminUser)
            ->post(route('employees.store'), $this->storePayload('7999', 'Late Photo Person'))
            ->assertRedirect();
        $this->assertNull(Employee::where('employee_id', '7999')->firstOrFail()->photo_path);

        // Baad mein photo upload karo, dobara save ki zaroorat nahi.
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.photos'), ['photos' => [$this->fakeJpeg('7999.jpg')]])
            ->assertRedirect(route('employees.import'));

        $employee = Employee::where('employee_id', '7999')->firstOrFail();
        $this->assertNotNull($employee->photo_path);
        Storage::disk('public')->assertExists($employee->photo_path);
        $this->assertNull(BulkPhotoService::stagedPath('7999'));
    }

    public function test_reupload_replaces_instead_of_duplicating(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.photos'), ['photos' => [$this->fakeJpeg('7002.jpg')]]);
        $firstPath = $this->staffEmployee->fresh()->photo_path;
        $this->assertNotNull($firstPath);
        $countBefore = Employee::count();

        // Dobara wahi ID ki photo, naya file.
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.photos'), ['photos' => [$this->fakeJpeg('7002.jpg')]]);

        $this->assertSame($countBefore, Employee::count());
        $secondPath = $this->staffEmployee->fresh()->photo_path;
        $this->assertNotNull($secondPath);
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertExists($secondPath);
        // Purani file delete ho gayi, ek hi photo baaki hai.
        Storage::disk('public')->assertMissing($firstPath);
    }

    public function test_direct_photo_wins_over_staged_and_discards_staged(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.photos'), ['photos' => [$this->fakeJpeg('7999.jpg')]]);
        $this->assertNotNull(BulkPhotoService::stagedPath('7999'));

        $this->actingAs($this->adminUser)
            ->post(route('employees.store'), $this->storePayload('7999', 'Direct Photo Person', [
                'photo' => $this->fakeJpeg('direct.jpg'),
            ]))
            ->assertRedirect();

        $employee = Employee::where('employee_id', '7999')->firstOrFail();
        $this->assertNotNull($employee->photo_path);
        Storage::disk('public')->assertExists($employee->photo_path);
        // Staged file bekar ho gayi, hata di gayi.
        $this->assertNull(BulkPhotoService::stagedPath('7999'));
    }

    public function test_csv_import_attaches_staged_photo_and_lists_photo_skipped(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.photos'), ['photos' => [$this->fakeJpeg('7101.jpg')]]);

        $csv = $this->csv([
            $this->validRow('7101', 'Photo Person'),
            $this->validRow('7102', 'No Photo Person'),
        ]);
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), ['file' => UploadedFile::fake()->createWithContent('employees.csv', $csv)])
            ->assertOk();

        $response = $this->actingAs($this->adminUser)
            ->post(route('employees.import.confirm'));
        $response->assertRedirect(route('employees.index'));

        $this->assertNotNull(Employee::where('employee_id', '7101')->firstOrFail()->photo_path);
        $this->assertNull(Employee::where('employee_id', '7102')->firstOrFail()->photo_path);
        $response->assertSessionHas('photo_skipped', [
            ['employee_id' => '7102', 'name' => 'No Photo Person'],
        ]);
        $this->assertFalse(session()->has('import_skipped'));
    }

    public function test_csv_confirm_lists_skipped_duplicates_by_name(): void
    {
        $csv = $this->csv([
            $this->validRow('7002', 'Hacker Name', ['email' => 'new@uni.local']),
            $this->validRow('7101', 'Actually New'),
        ]);
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.preview'), ['file' => UploadedFile::fake()->createWithContent('employees.csv', $csv)])
            ->assertOk();

        $response = $this->actingAs($this->adminUser)
            ->post(route('employees.import.confirm'));
        $response->assertRedirect(route('employees.index'));

        // Maujood record bilkul waisa hi hai, overwrite nahi hua.
        $this->assertSame('Staff User', Employee::where('employee_id', '7002')->firstOrFail()->name);
        $response->assertSessionHas('import_skipped', [
            ['employee_id' => '7002', 'name' => 'Hacker Name', 'reason' => 'duplicate ID'],
        ]);
    }

    public function test_staged_photos_are_not_publicly_reachable(): void
    {
        $this->actingAs($this->adminUser)
            ->post(route('employees.import.photos'), ['photos' => [$this->fakeJpeg('7999.jpg')]]);
        $this->assertSame('staged-photos/7999.jpg', BulkPhotoService::stagedPath('7999'));

        // Staged path ka koi public URL nahi banta.
        $this->assertNull(ProfilePhotoService::url('staged-photos/7999.jpg'));
        // Authenticated photo route bhi staged path par 404 deta hai.
        $this->actingAs($this->adminUser)
            ->get(route('profile-photos.show', ['path' => 'staged-photos/7999.jpg']))
            ->assertNotFound();
        $this->get(route('profile-photos.show', ['path' => 'staged-photos/7999.jpg']))
            ->assertNotFound();
    }

    public function test_photos_upload_allowed_for_hr(): void
    {
        // Bulk photo upload rides on the import gate (Haroon,
        // 2026-12-07): HR imports, so HR stages photos too.
        $this->actingAs($this->hrUser)
            ->post(route('employees.import.photos'), ['photos' => [$this->fakeJpeg('7002.jpg')]])
            ->assertRedirect(route('employees.import'));

        $this->assertNotNull($this->staffEmployee->fresh()->photo_path);
    }

    /** Minimal 1x1 PNG, sirf header (stage() MIME + size check ke liye). */
    protected function fakePng(string $name): UploadedFile
    {
        $png = hex2bin('89504e470d0a1a0a').pack('N', 13).'IHDR'
            .pack('N', 1).pack('N', 1).chr(8).chr(2).chr(0).chr(0).chr(0)
            .pack('N', 0).pack('N', 0).'IEND'.pack('N', 0);

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    /**
     * Tech review (2026-12-08): attach fail ho to chup nahi rehta.
     * Public save fail ho to warning log hoti hai, staged file
     * rehti hai (agle save par dobara try hogi), aur employee ki
     * photo_path khaali rehti hai - aadhi photo kabhi nahi lagti.
     */
    public function test_attach_failure_logs_warning_and_keeps_staged_file(): void
    {
        Storage::disk('local')->put('staged-photos/7002.jpg', 'fake-jpeg-bytes');
        // Public disk par 'profile-photos' ko file bana do, folder
        // nahi - writeStream phir fail hota hai.
        Storage::disk('public')->put(ProfilePhotoService::DIRECTORY, 'not-a-directory');

        Log::spy();

        $result = BulkPhotoService::attachStaged($this->staffEmployee->fresh());

        $this->assertFalse($result['attached']);
        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context) {
            return $message === 'Staged photo attach failed'
                && ($context['employee_id'] ?? null) === '7002';
        });
        // Staged file zinda hai, dobara try ho sakti hai.
        $this->assertNotNull(BulkPhotoService::stagedPath('7002'));
        $this->assertNull($this->staffEmployee->fresh()->photo_path);
    }

    /**
     * Tech review (2026-12-08): stage() pehle nayi file save karta
     * hai, phir doosri extension wali purani staged file hatata hai.
     * Purani file tab hi jati hai jab nayi aa gayi ho.
     */
    public function test_stage_replaces_staged_file_of_another_extension(): void
    {
        Storage::disk('local')->put('staged-photos/9999.jpg', 'fake-jpeg-bytes');
        $this->assertSame('staged-photos/9999.jpg', BulkPhotoService::stagedPath('9999'));

        $result = BulkPhotoService::stage($this->fakePng('9999.png'));

        $this->assertSame('staged', $result['status']);
        $this->assertSame('staged-photos/9999.png', BulkPhotoService::stagedPath('9999'));
        Storage::disk('local')->assertMissing('staged-photos/9999.jpg');
    }
}
