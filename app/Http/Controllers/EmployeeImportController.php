<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Services\BulkPhotoService;
use App\Services\EmployeeCsvService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV employee import / export (Haroon, 2026-12-06 - company
 * onboarding must-have).
 *
 * Flow: template download → upload → PREVIEW (counts + invalid rows
 * with reasons) → Confirm commits the valid rows only. The uploaded
 * file is stored under storage/app/imports/{token}.csv between
 * preview and confirm and deleted afterwards - never in the session
 * (a 1000-row file would not fit there). Confirm re-validates from
 * the stored file, so a record created between preview and confirm
 * correctly becomes a skip instead of a duplicate.
 *
 * Import creates EMPLOYEE records only - never login Users, never
 * passwords. Every imported employee gets default leave balances
 * for the current year via LeaveBalance::ensureFor(). Duplicates
 * are skipped + reported, never overwritten.
 *
 * Access: import = admin + HR (gate manage-employee-records -
 * HR holds it by default, super_admin can turn it OFF on the
 * Role Rights page). Export = admin/super_admin/HR (all
 * departments) + department manager (own department only);
 * employee role gets 403 (gate export-employees). Every import
 * and export is audited.
 */
class EmployeeImportController extends Controller
{
    /** The import page: upload form + column list + help. */
    public function create(): View
    {
        Gate::authorize('manage-employee-records');

        return view('employees.import', [
            'columns' => EmployeeCsvService::COLUMNS,
        ]);
    }

    /** The CSV template (header row only - see EmployeeCsvService). */
    public function template(): StreamedResponse
    {
        Gate::authorize('manage-employee-records');

        return response()->streamDownload(
            fn () => print EmployeeCsvService::templateCsv(),
            'employee-import-template.csv',
            ['Content-Type' => 'text/csv']
        );
    }

    /**
     * Upload + validate + show the preview. Stores the file for the
     * confirm step and keeps only its token + original name + mode in
     * the session.
     */
    public function preview(Request $request): View|RedirectResponse
    {
        Gate::authorize('manage-employee-records');

        $data = $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:'.EmployeeCsvService::MAX_KILOBYTES,
            'mode' => 'nullable|in:add,update',
        ]);
        $mode = $data['mode'] ?? 'add';

        $contents = file_get_contents($data['file']->getRealPath());
        $parsed = EmployeeCsvService::parse($contents);
        if (isset($parsed['error'])) {
            return back()->withErrors(['file' => $parsed['error']]);
        }

        // M-2 fix (review 2026-12-07): department_manager rows are
        // valid only when the importer is a super_admin; admin /
        // super_admin rows are never valid. The flag travels from
        // the acting login, so preview and confirm agree.
        // Update mode (Haroon, 2026-12-07): rows match by employee_id
        // and only change what the file actually changes. Blank fields
        // keep the old value.
        $result = $mode === 'update'
            ? EmployeeCsvService::validateUpdateRows($parsed['rows'], auth()->user()->isSuperAdmin(), auth()->user())
            : EmployeeCsvService::validateRows($parsed['rows'], auth()->user()->isSuperAdmin(), auth()->user());
        $token = Str::random(40);
        Storage::disk('local')->put('imports/'.$token.'.csv', $contents);
        $request->session()->put('employee_import', [
            'token' => $token,
            'filename' => $data['file']->getClientOriginalName(),
            'mode' => $mode,
        ]);

        return view('employees.import-preview', [
            'filename' => $data['file']->getClientOriginalName(),
            'mode' => $mode,
            'validCount' => count($result['valid']),
            'invalid' => $result['invalid'],
            'skipped' => $result['skipped'],
            'updates' => $mode === 'update' ? $result['valid'] : [],
        ]);
    }

    /**
     * Commit the valid rows from the stored file. Re-validates, so
     * the counts can shift if data changed since the preview.
     */
    public function confirm(Request $request): RedirectResponse
    {
        Gate::authorize('manage-employee-records');

        $stored = $request->session()->get('employee_import');
        if (! is_array($stored) || empty($stored['token'])) {
            return redirect()->route('employees.import')
                ->withErrors(['file' => 'No import is waiting - upload a file first.']);
        }

        $path = 'imports/'.$stored['token'].'.csv';
        if (! Storage::disk('local')->exists($path)) {
            $request->session()->forget('employee_import');
            return redirect()->route('employees.import')
                ->withErrors(['file' => 'The uploaded file expired - upload it again.']);
        }

        $parsed = EmployeeCsvService::parse(Storage::disk('local')->get($path));
        if (isset($parsed['error'])) {
            Storage::disk('local')->delete($path);
            $request->session()->forget('employee_import');
            return redirect()->route('employees.import')
                ->withErrors(['file' => $parsed['error']]);
        }

        // Update mode (Haroon, 2026-12-07): rows match by employee_id
        // and only change what the file actually changes. Unknown IDs
        // are skipped, never created. Leave balances untouched.
        $mode = $stored['mode'] ?? 'add';
        if ($mode === 'update') {
            return $this->confirmUpdate($request, $stored, $path, $parsed);
        }

        // Same M-2 rule as preview(): re-validated from the stored
        // file, with the same super_admin flag - a row that was
        // invalid at preview can never become valid at confirm.
        $result = EmployeeCsvService::validateRows($parsed['rows'], auth()->user()->isSuperAdmin(), auth()->user());

        // Q2 fix (security audit, 2026-12-08): token PEHLE consume
        // karo (stored file delete + session forget), loop se PEHLE.
        // Pehle token loop ke baad consume hota tha, is liye do
        // concurrent confirm dono session check pass kar leti thin
        // aur doosri unique index par 500 deti thi, aadhi import
        // likhne ke baad. Ab doosri confirm ko "No import is
        // waiting" milta hai. Yeh dobara submit ka dafa NAHI hai,
        // sirf token jaldi khatam karna hai.
        Storage::disk('local')->delete($path);
        $request->session()->forget('employee_import');

        $imported = 0;
        $photoSkipped = [];
        $duplicateSkipped = [];
        // Poora loop ek transaction mein hai: beech mein koi error
        // aaye to aadhi import persist NAHI hoti, sab rollback hota
        // hai. Yeh transaction doosri confirm se NAHI bachata (woh
        // token se rukti hai), sirf aadhi import se bachata hai.
        DB::transaction(function () use ($result, &$imported, &$photoSkipped, &$duplicateSkipped) {
            foreach ($result['valid'] as $row) {
                $attributes = $row['attributes'];
                // 'role' is NOT mass-assignable - explicit assignment
                // only, same as EmployeeController::store().
                $role = $attributes['role'];
                unset($attributes['role']);
                try {
                    // Andar wali transaction ek savepoint hai:
                    // PostgreSQL mein ek fail hone wali statement
                    // poori transaction kharab kar deti hai, is liye
                    // create apne savepoint mein hai, taake duplicate
                    // row skip ho aur baaki rows phir bhi import hon.
                    // SQLite par bhi yeh theek hai. Yeh savepoint
                    // sirf create + balances ke liye hai, photo
                    // attach file ka kaam hai, DB ka nahi.
                    $employee = DB::transaction(function () use ($attributes, $role) {
                        $employee = Employee::create($attributes);
                        $employee->role = $role;
                        $employee->save();
                        foreach (array_keys(LeaveBalance::DEFAULT_ENTITLEMENT) as $type) {
                            LeaveBalance::ensureFor((int) $employee->id, $type, null, $employee->fresh());
                        }

                        return $employee;
                    });
                } catch (QueryException $e) {
                    // 23xxx = unique index (employee_id / email):
                    // doosri concurrent confirm ne yeh row beech
                    // mein bana li. Row ko duplicate ki tarah skip
                    // karo, poori import fail NAHI hoti. Koi aur
                    // error dobara throw hota hai (chhupaya nahi jata).
                    if (! str_starts_with((string) $e->getCode(), '23')) {
                        throw $e;
                    }
                    $duplicateSkipped[] = [
                        'employee_id' => $attributes['employee_id'] ?? '',
                        'name' => $attributes['name'] ?? '',
                        'reason' => str_contains((string) $e->getMessage(), 'email')
                            ? 'email already exists - skipped, existing record unchanged.'
                            : 'employee_id already exists - skipped, existing record unchanged.',
                    ];
                    continue;
                }
                // Bulk photo (Haroon, 2026-12-07): staged photo ho to
                // attach karo, na mile to skip list mein daalo, import
                // kabhi fail nahi hoti.
                $photoResult = BulkPhotoService::attachStaged($employee);
                if ($photoResult['replaced'] !== null) {
                    ProfilePhotoService::delete($photoResult['replaced']);
                }
                if (! $photoResult['attached']) {
                    $photoSkipped[] = ['employee_id' => $employee->employee_id, 'name' => $employee->name];
                }
                $imported++;
            }
        });

        $skipped = array_merge($result['skipped'], $duplicateSkipped);

        AuditLog::record('employees.imported', null, null, [
            'filename' => $stored['filename'] ?? 'unknown',
            'imported' => $imported,
            'skipped' => count($skipped),
            'failed' => count($result['invalid']),
        ]);

        $redirect = redirect()->route('employees.index')
            ->with('success', 'Imported '.$imported.' employee(s). '.count($skipped).' skipped (duplicates), '.count($result['invalid']).' failed validation.');

        // Skipped list (Haroon, 2026-12-07): counts nahi, naam bhi,
        // kaun si rows skip hui aur kyun. Duplicates kabhi overwrite
        // nahi hote, is liye reason hamesha duplicate hi hota hai.
        if ($skipped !== []) {
            $redirect->with('import_skipped', array_map(fn ($row) => [
                'employee_id' => $row['employee_id'],
                'name' => $row['name'] ?? '',
                'reason' => str_contains($row['reason'], 'email') ? 'duplicate email' : 'duplicate ID',
            ], $skipped));
        }

        // Photo skip list (Haroon, 2026-12-07): jin imported
        // employees ki photo nahi lagi, un ke ID + naam.
        if ($photoSkipped !== []) {
            $redirect->with('photo_skipped', $photoSkipped);
        }

        return $redirect;
    }

    /**
     * Update mode confirm (Haroon, 2026-12-07): apply the validated
     * updates. Only existing employees change; unknown IDs were
     * already skipped at validation. Leave balances are never
     * touched here. Role changes sync the linked login too, so the
     * Gate role and the HR record never drift apart.
     */
    protected function confirmUpdate(Request $request, array $stored, string $path, array $parsed): RedirectResponse
    {
        $result = EmployeeCsvService::validateUpdateRows($parsed['rows'], auth()->user()->isSuperAdmin(), auth()->user());

        // Q2 fix (security audit, 2026-12-08): token PEHLE consume
        // karo (stored file delete + session forget), loop se PEHLE
        // - confirm() wala hi reason (dobara confirm "No import is
        // waiting" deti hai, aadhi update ke baad 500 nahi).
        Storage::disk('local')->delete($path);
        $request->session()->forget('employee_import');

        $updated = 0;
        $photoSkipped = [];
        // Poora loop ek transaction mein hai: beech mein koi error
        // aaye to aadhi update persist NAHI hoti, sab rollback hota
        // hai. Update mein create nahi hai, is liye yahan 23xxx
        // catch nahi chahiye (row pehle se hai, unique index par
        // nahi takrata).
        DB::transaction(function () use ($result, &$updated, &$photoSkipped) {
            foreach ($result['valid'] as $row) {
                $employee = $row['employee'];
                $attributes = $row['attributes'];
                // 'role' is NOT mass-assignable, explicit assignment only.
                $role = $attributes['role'] ?? null;
                unset($attributes['role']);
                // Team 7 adversarial (2026-12-15): CSV se email
                // badle to bhi linked login ki sessions maren -
                // employee form wala hi identity rule, teesra raasta.
                $emailChanged = array_key_exists('email', $attributes)
                    && $attributes['email'] !== $employee->email;
                $employee->update($attributes);
                if ($emailChanged && $employee->user) {
                    $employee->user->invalidateAllSessions(); // driver-independent (Team 2 session_version)
                }
                if ($role !== null) {
                    $employee->role = $role;
                    $employee->save();
                    $user = $employee->user;
                    if ($user !== null && $user->role !== $role) {
                        $user->role = $role;
                        $user->save();
                        // Security retest (2026-12-12): CSV se role
                        // badle to bhi purani sessions khatam karo,
                        // employee form wali hi wajah se. Yeh sirf
                        // session saaf karta hai, import nahi badalta.
                        $user->invalidateAllSessions();
                    }
                }
                // Bulk photo (Haroon, 2026-12-07): staged photo ho to
                // attach karo. Photo na lage to skip list mein daalo.
                $photoResult = BulkPhotoService::attachStaged($employee);
                if ($photoResult['replaced'] !== null) {
                    ProfilePhotoService::delete($photoResult['replaced']);
                }
                if (! $photoResult['attached'] && $employee->photo_path === null) {
                    $photoSkipped[] = ['employee_id' => $employee->employee_id, 'name' => $employee->name];
                }
                $updated++;
            }
        });

        AuditLog::record('employees.bulk_updated', null, null, [
            'filename' => $stored['filename'] ?? 'unknown',
            'updated' => $updated,
            'skipped' => count($result['skipped']),
            'failed' => count($result['invalid']),
        ]);

        $redirect = redirect()->route('employees.index')
            ->with('success', 'Updated '.$updated.' employee(s). '.count($result['skipped']).' skipped, '.count($result['invalid']).' failed validation.');

        // Skipped list (Haroon, 2026-12-07): counts nahi, naam bhi,
        // kaun si rows skip hui aur kyun.
        if ($result['skipped'] !== []) {
            $redirect->with('import_skipped', array_map(fn ($row) => [
                'employee_id' => $row['employee_id'],
                'name' => $row['name'] ?? '',
                'reason' => $row['reason'],
            ], $result['skipped']));
        }

        // Photo skip list (Haroon, 2026-12-07): jin updated
        // employees ki photo nahi lagi, un ke ID + naam.
        if ($photoSkipped !== []) {
            $redirect->with('photo_skipped', $photoSkipped);
        }

        return $redirect;
    }

    /**
     * Bulk photo upload (Haroon, 2026-12-07): photos named by
     * employee ID (7044.jpg). Matching employee ho to photo foran
     * attach hoti hai, warna staged rehti hai, employee banne par
     * khud lag jati hai. Galat file poori upload fail nahi karti,
     * summary mein bataya jata hai kaun si lagi, kaun si staged
     * hui aur kaun si kyun skip hui.
     */
    public function photos(Request $request): RedirectResponse
    {
        Gate::authorize('manage-employee-records');

        $request->validate([
            'photos' => 'required|array|max:'.BulkPhotoService::MAX_FILES,
            // Security audit Q3 (2026-12-09): route par hi image +
            // 2 MB cap lagao. Pehle sirf file tha, is liye 200 files
            // 400 MB tak upload ho sakti thin, service baad mein
            // rokta tha. Ab galat ya bari file pehle hi ruk jati hai.
            'photos.*' => 'file|image|max:2048',
        ]);

        $results = [];
        foreach ($request->file('photos', []) as $file) {
            $results[] = BulkPhotoService::stage($file, auth()->user());
        }

        $attached = array_values(array_filter($results, fn ($r) => $r['status'] === 'attached'));
        $staged = array_values(array_filter($results, fn ($r) => $r['status'] === 'staged'));
        $invalid = array_values(array_filter($results, fn ($r) => $r['status'] === 'invalid'));

        AuditLog::record('employees.photos_uploaded', null, null, [
            'attached' => count($attached),
            'staged' => count($staged),
            'invalid' => count($invalid),
        ]);

        return redirect()->route('employees.import')->with('photo_summary', [
            'attached' => array_map(fn ($r) => ['employee_id' => $r['employee_id'], 'name' => $r['name']], $attached),
            'staged' => array_map(fn ($r) => ['employee_id' => $r['employee_id']], $staged),
            'invalid' => array_map(fn ($r) => ['file' => $r['file'], 'reason' => $r['reason']], $invalid),
        ]);
    }

    /** Export employees as CSV - same columns as the template. */
    public function export(): StreamedResponse
    {
        Gate::authorize('export-employees');

        $user = auth()->user();
        $scope = 'all departments';
        $query = Employee::with(['department', 'shift'])->orderBy('name')->orderBy('id');
        // Department Manager: own department only (admin / HR see all).
        if ($user->isDepartmentManager()) {
            $query->where('department_id', $user->managedDepartmentId());
            $scope = 'own department ('.($user->employee?->department?->name ?? 'none').')';
        }

        // Q9 (security audit 2026-12-08): count ek COUNT query se,
        // rows chunk(500) mein stream hon, poori list memory mein
        // na aaye. Pehle get() + toCsv() poori CSV ek string mein
        // banata tha.
        $count = (clone $query)->count();

        AuditLog::record('employees.exported', null, null, [
            'scope' => $scope,
            'count' => $count,
        ]);

        return response()->streamDownload(
            function () use ($query) {
                $out = fopen('php://output', 'w');
                fputcsv($out, EmployeeCsvService::COLUMNS);
                $query->chunk(500, function ($employees) use ($out) {
                    // exportRows() pehli row header deta hai, har
                    // chunk ki rows sirf header ke baad wali hain.
                    // Rows pehle se CsvSanitizer se guzri hui hain.
                    foreach (array_slice(EmployeeCsvService::exportRows($employees), 1) as $row) {
                        fputcsv($out, $row);
                    }
                });
                fclose($out);
            },
            'employees-'.now()->format('Y-m-d').'.csv',
            ['Content-Type' => 'text/csv']
        );
    }
}
