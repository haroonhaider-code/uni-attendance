<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Services\EmployeeCsvService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV employee import / export (Haroon, 2026-12-06 — company
 * onboarding must-have).
 *
 * Flow: template download → upload → PREVIEW (counts + invalid rows
 * with reasons) → Confirm commits the valid rows only. The uploaded
 * file is stored under storage/app/imports/{token}.csv between
 * preview and confirm and deleted afterwards — never in the session
 * (a 1000-row file would not fit there). Confirm re-validates from
 * the stored file, so a record created between preview and confirm
 * correctly becomes a skip instead of a duplicate.
 *
 * Import creates EMPLOYEE records only — never login Users, never
 * passwords. Every imported employee gets default leave balances
 * for the current year via LeaveBalance::ensureFor(). Duplicates
 * are skipped + reported, never overwritten.
 *
 * Access: import = super_admin/admin only (gate import-employees).
 * Export = admin/super_admin/HR (all departments) + department
 * manager (own department only); employee role gets 403 (gate
 * export-employees). Every import and export is audited.
 */
class EmployeeImportController extends Controller
{
    /** The import page: upload form + column list + help. */
    public function create(): View
    {
        Gate::authorize('import-employees');

        return view('employees.import', [
            'columns' => EmployeeCsvService::COLUMNS,
        ]);
    }

    /** The CSV template (header row only — see EmployeeCsvService). */
    public function template(): StreamedResponse
    {
        Gate::authorize('import-employees');

        return response()->streamDownload(
            fn () => print EmployeeCsvService::templateCsv(),
            'employee-import-template.csv',
            ['Content-Type' => 'text/csv']
        );
    }

    /**
     * Upload + validate + show the preview. Stores the file for the
     * confirm step and keeps only its token + original name in the
     * session.
     */
    public function preview(Request $request): View|RedirectResponse
    {
        Gate::authorize('import-employees');

        $data = $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:'.EmployeeCsvService::MAX_KILOBYTES,
        ]);

        $contents = file_get_contents($data['file']->getRealPath());
        $parsed = EmployeeCsvService::parse($contents);
        if (isset($parsed['error'])) {
            return back()->withErrors(['file' => $parsed['error']]);
        }

        // M-2 fix (review 2026-12-07): department_manager rows are
        // valid only when the importer is a super_admin; admin /
        // super_admin rows are never valid. The flag travels from
        // the acting login, so preview and confirm agree.
        $result = EmployeeCsvService::validateRows($parsed['rows'], auth()->user()->isSuperAdmin());
        $token = Str::random(40);
        Storage::disk('local')->put('imports/'.$token.'.csv', $contents);
        $request->session()->put('employee_import', [
            'token' => $token,
            'filename' => $data['file']->getClientOriginalName(),
        ]);

        return view('employees.import-preview', [
            'filename' => $data['file']->getClientOriginalName(),
            'validCount' => count($result['valid']),
            'invalid' => $result['invalid'],
            'skipped' => $result['skipped'],
        ]);
    }

    /**
     * Commit the valid rows from the stored file. Re-validates, so
     * the counts can shift if data changed since the preview.
     */
    public function confirm(Request $request): RedirectResponse
    {
        Gate::authorize('import-employees');

        $stored = $request->session()->get('employee_import');
        if (! is_array($stored) || empty($stored['token'])) {
            return redirect()->route('employees.import')
                ->withErrors(['file' => 'No import is waiting — upload a file first.']);
        }

        $path = 'imports/'.$stored['token'].'.csv';
        if (! Storage::disk('local')->exists($path)) {
            $request->session()->forget('employee_import');
            return redirect()->route('employees.import')
                ->withErrors(['file' => 'The uploaded file expired — upload it again.']);
        }

        $parsed = EmployeeCsvService::parse(Storage::disk('local')->get($path));
        if (isset($parsed['error'])) {
            Storage::disk('local')->delete($path);
            $request->session()->forget('employee_import');
            return redirect()->route('employees.import')
                ->withErrors(['file' => $parsed['error']]);
        }

        // Same M-2 rule as preview(): re-validated from the stored
        // file, with the same super_admin flag - a row that was
        // invalid at preview can never become valid at confirm.
        $result = EmployeeCsvService::validateRows($parsed['rows'], auth()->user()->isSuperAdmin());
        $imported = 0;
        foreach ($result['valid'] as $row) {
            $attributes = $row['attributes'];
            // 'role' is NOT mass-assignable — explicit assignment
            // only, same as EmployeeController::store().
            $role = $attributes['role'];
            unset($attributes['role']);
            $employee = Employee::create($attributes);
            $employee->role = $role;
            $employee->save();
            foreach (array_keys(LeaveBalance::DEFAULT_ENTITLEMENT) as $type) {
                LeaveBalance::ensureFor((int) $employee->id, $type, null, $employee->fresh());
            }
            $imported++;
        }

        Storage::disk('local')->delete($path);
        $request->session()->forget('employee_import');

        AuditLog::record('employees.imported', null, null, [
            'filename' => $stored['filename'] ?? 'unknown',
            'imported' => $imported,
            'skipped' => count($result['skipped']),
            'failed' => count($result['invalid']),
        ]);

        return redirect()->route('employees.index')
            ->with('success', 'Imported '.$imported.' employee(s). '.count($result['skipped']).' skipped (duplicates), '.count($result['invalid']).' failed validation.');
    }

    /** Export employees as CSV — same columns as the template. */
    public function export(): StreamedResponse
    {
        Gate::authorize('export-employees');

        $user = auth()->user();
        $scope = 'all departments';
        $query = Employee::with(['department', 'shift'])->orderBy('name');
        // Department Manager: own department only (admin / HR see all).
        if ($user->isDepartmentManager()) {
            $query->where('department_id', $user->managedDepartmentId());
            $scope = 'own department ('.($user->employee?->department?->name ?? 'none').')';
        }

        $employees = $query->get();
        $count = $employees->count();

        AuditLog::record('employees.exported', null, null, [
            'scope' => $scope,
            'count' => $count,
        ]);

        return response()->streamDownload(
            fn () => print EmployeeCsvService::toCsv(EmployeeCsvService::exportRows($employees)),
            'employees-'.now()->format('Y-m-d').'.csv',
            ['Content-Type' => 'text/csv']
        );
    }
}
