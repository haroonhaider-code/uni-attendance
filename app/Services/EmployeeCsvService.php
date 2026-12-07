<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * CSV employee import / export (Haroon, 2026-12-06 — company
 * onboarding must-have: a company already has its employee data in
 * a sheet and cannot add employees one by one).
 *
 * One template, one round-trip: export → edit → import works, because
 * export writes exactly the columns the import reads. Departments and
 * shifts are matched by NAME (what a sheet has), not by id.
 *
 * Rules, enforced here so the controller and the tests share them:
 * - Header must be exactly COLUMNS, in order.
 * - Required: employee_id, name. Role blank = employee; otherwise
 *   one of the importable roles (employee, hr, it,
 *   department_manager). Admin / super_admin can NEVER be imported
 *   (M-2 fix, review 2026-12-07): admin logins are standalone and
 *   are created by a super_admin, never from a CSV file - a plain
 *   admin could otherwise plant a phantom super_admin employee
 *   record. department_manager only when the importer is a
 *   super_admin (the $allowDepartmentManager flag, passed by the
 *   controller from the acting login). Email blank = none; otherwise valid +
 *   unique. Department / shift blank = none; otherwise must exist
 *   (by name, case-insensitive). Dates Y-m-d (joining_date <= today,
 *   date_of_birth < today). Category blank or Faculty/Staff.
 *   is_active blank = active; yes/1/true/active = active,
 *   no/0/false/inactive = inactive.
 * - Duplicates (employee_id or email already in the database, or
 *   twice in the same file) are SKIPPED and reported — NEVER
 *   silently overwritten. A skipped row is not an error: it just
 *   does not change anything.
 * - Import creates EMPLOYEE records only — never login Users, never
 *   passwords. Leave balances come from LeaveBalance::ensureFor()
 *   (called by the controller, not here).
 * - Formula cells on export (values starting with =, +, - or @,
 *   after trimming) are prefixed with a single quote so the CSV
 *   cannot inject a spreadsheet formula.
 */
class EmployeeCsvService
{
    public const COLUMNS = [
        'employee_id',
        'name',
        'email',
        'designation',
        'department',
        'shift',
        'role',
        'joining_date',
        'date_of_birth',
        'category',
        'campus',
        'specialization',
        'is_active',
    ];

    public const ROLES = ['employee', 'hr', 'it', 'department_manager', 'admin', 'super_admin'];

    /**
     * Roles a CSV file may carry (M-2 fix, review 2026-12-07).
     * ROLES above is the full set the export writes (existing
     * records may hold admin / super_admin); this is the subset
     * an import may CREATE. Admin / super_admin are never
     * importable - admin logins are standalone. department_manager
     * is importable only when the importer is a super_admin (see
     * validateRows() $allowDepartmentManager).
     */
    public const IMPORTABLE_ROLES = ['employee', 'hr', 'it', 'department_manager'];

    /** Max upload size (KB) — 2 MB is plenty for a few thousand rows. */
    public const MAX_KILOBYTES = 2048;

    /** The template file: the header row only (no sample rows — a sample would be imported if the user forgot to delete it). */
    public static function templateCsv(): string
    {
        return self::toCsv([self::COLUMNS]);
    }

    /** One CSV document from rows of values (fputcsv escaping). */
    public static function toCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /** Export rows for the given employees, same columns as the template. */
    public static function exportRows(Collection $employees): array
    {
        $rows = [self::COLUMNS];
        foreach ($employees as $employee) {
            $rows[] = [
                self::escapeFormula((string) $employee->employee_id),
                self::escapeFormula((string) $employee->name),
                self::escapeFormula((string) ($employee->email ?? '')),
                self::escapeFormula((string) ($employee->designation ?? '')),
                self::escapeFormula((string) ($employee->department?->name ?? '')),
                self::escapeFormula((string) ($employee->shift?->name ?? '')),
                self::escapeFormula((string) ($employee->role ?? 'employee')),
                self::escapeFormula($employee->joining_date ? $employee->joining_date->format('Y-m-d') : ''),
                self::escapeFormula($employee->date_of_birth ? $employee->date_of_birth->format('Y-m-d') : ''),
                self::escapeFormula((string) ($employee->category ?? '')),
                self::escapeFormula((string) ($employee->campus ?? '')),
                self::escapeFormula((string) ($employee->specialization ?? '')),
                $employee->is_active ? 'yes' : 'no',
            ];
        }

        return $rows;
    }

    /**
     * Prefix a value that would be a spreadsheet formula with a single
     * quote. Plain text is returned untouched.
     */
    public static function escapeFormula(string $value): string
    {
        $trimmed = ltrim($value, " \t");
        if ($trimmed !== '' && in_array($trimmed[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * Parse raw CSV text into data rows. Returns ['rows' => [...]] or
     * ['error' => '...'] when the header is wrong or the file is empty.
     * Each row: ['line' => int (1-based, header is line 1), 'data' =>
     * [column => value]].
     */
    public static function parse(string $contents): array
    {
        // Strip a UTF-8 BOM (Excel writes one) so the first header
        // still matches.
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        $lines = preg_split('/\r\n|\r|\n/', $contents);
        $lines = array_values(array_filter($lines, fn ($line) => trim($line) !== ''));

        if ($lines === []) {
            return ['error' => 'The file is empty — it must have the header row and at least one employee row.'];
        }

        $header = str_getcsv(array_shift($lines));
        $header = array_map('trim', $header);
        if ($header !== self::COLUMNS) {
            return ['error' => 'The header row must be exactly: '.implode(', ', self::COLUMNS).'.'];
        }

        $rows = [];
        foreach ($lines as $index => $line) {
            $values = str_getcsv($line);
            if (count($values) !== count(self::COLUMNS)) {
                $rows[] = [
                    'line' => $index + 2,
                    'data' => [],
                    'errors' => ['Row has '.count($values).' columns, expected '.count(self::COLUMNS).'.'],
                ];
                continue;
            }
            $rows[] = [
                'line' => $index + 2,
                'data' => array_combine(self::COLUMNS, array_map('trim', $values)),
                'errors' => [],
            ];
        }

        return ['rows' => $rows];
    }

    /**
     * Validate parsed rows. Returns:
     *   valid   — rows ready to create [['line' => n, 'attributes' => [...]]]
     *   invalid — rows that cannot be imported [['line' => n, 'employee_id' => ..., 'errors' => [...]]]
     *   skipped — duplicates [['line' => n, 'employee_id' => ..., 'reason' => '...']]
     *
     * $allowDepartmentManager is true only when the importer is a
     * super_admin (the controller passes it from the acting login).
     * A plain admin importing a department_manager row gets that row
     * rejected, never created - a Head must be made by a super_admin.
     */
    public static function validateRows(array $rows, bool $allowDepartmentManager = false): array
    {
        $departments = Department::orderBy('name')->get()->keyBy(fn ($d) => mb_strtolower(trim($d->name)));
        $shifts = Shift::orderBy('name')->get()->keyBy(fn ($s) => mb_strtolower(trim($s->name)));
        $existingIds = Employee::query()->pluck('employee_id')->map(fn ($v) => mb_strtolower(trim((string) $v)))->all();
        $existingEmails = Employee::query()->whereNotNull('email')->pluck('email')->map(fn ($v) => mb_strtolower(trim((string) $v)))->all();

        $valid = [];
        $invalid = [];
        $skipped = [];
        $seenIds = [];
        $seenEmails = [];

        foreach ($rows as $row) {
            $line = $row['line'];
            $data = $row['data'];
            $employeeId = $data['employee_id'] ?? '';
            $errors = $row['errors'];

            if ($data === []) {
                $invalid[] = ['line' => $line, 'employee_id' => '', 'errors' => $errors];
                continue;
            }

            if ($employeeId === '') {
                $errors[] = 'employee_id is required.';
            }
            if (($data['name'] ?? '') === '') {
                $errors[] = 'name is required.';
            }
            if (($data['email'] ?? '') !== '' && ! filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'email is not a valid email address.';
            }
            // Role is checked AFTER the duplicate check below, not
            // here (M-2, review 2026-12-07) - see the note there.
            $role = $data['role'] !== '' ? $data['role'] : 'employee';
            $department = null;
            if (($data['department'] ?? '') !== '') {
                $department = $departments->get(mb_strtolower($data['department']));
                if (! $department) {
                    $errors[] = 'department "'.$data['department'].'" does not exist.';
                }
            }
            $shift = null;
            if (($data['shift'] ?? '') !== '') {
                $shift = $shifts->get(mb_strtolower($data['shift']));
                if (! $shift) {
                    $errors[] = 'shift "'.$data['shift'].'" does not exist.';
                }
            }
            $joiningDate = self::parseDate($data['joining_date'] ?? '', 'joining_date', $errors);
            if ($joiningDate !== null && $joiningDate->isFuture()) {
                $errors[] = 'joining_date cannot be in the future.';
            }
            $dob = self::parseDate($data['date_of_birth'] ?? '', 'date_of_birth', $errors);
            if ($dob !== null && ! $dob->isBefore(Carbon::today())) {
                $errors[] = 'date_of_birth must be before today.';
            }
            if (($data['category'] ?? '') !== '' && ! in_array($data['category'], ['Faculty', 'Staff'], true)) {
                $errors[] = 'category must be Faculty or Staff.';
            }
            $isActive = self::parseActive($data['is_active'] ?? '', $errors);

            if ($errors !== []) {
                $invalid[] = ['line' => $line, 'employee_id' => $employeeId, 'errors' => $errors];
                continue;
            }

            // Duplicates: existing record, or twice in this file.
            // Skipped + reported — never overwritten.
            $idKey = mb_strtolower($employeeId);
            $emailKey = ($data['email'] ?? '') !== '' ? mb_strtolower($data['email']) : null;
            if (in_array($idKey, $existingIds, true) || isset($seenIds[$idKey])) {
                $skipped[] = ['line' => $line, 'employee_id' => $employeeId, 'reason' => 'employee_id already exists — skipped, existing record unchanged.'];
                continue;
            }
            if ($emailKey !== null && (in_array($emailKey, $existingEmails, true) || isset($seenEmails[$emailKey]))) {
                $skipped[] = ['line' => $line, 'employee_id' => $employeeId, 'reason' => 'email already exists — skipped, existing record unchanged.'];
                continue;
            }
            // M-2 role rule (review 2026-12-07) runs AFTER the
            // duplicate check on purpose: an exported row re-imported
            // is a duplicate and creates nothing, so it is skipped,
            // not rejected - export then import stays a no-op. The
            // rule bites only when a NEW privileged record would be
            // created: admin / super_admin never (the employee form
            // bans them too, and a CSV row must not be the way around
            // it), department_manager only when the importer is a
            // super_admin.
            $roleError = null;
            if (! in_array($role, self::ROLES, true)) {
                $roleError = 'role must be one of: '.implode(', ', self::ROLES).'.';
            } elseif (in_array($role, ['admin', 'super_admin'], true)) {
                $roleError = 'role '.$role.' cannot be imported - admin logins are standalone and are created by a super_admin, never from a CSV file.';
            } elseif ($role === 'department_manager' && ! $allowDepartmentManager) {
                $roleError = 'role department_manager can only be imported by a super_admin.';
            }
            if ($roleError !== null) {
                $invalid[] = ['line' => $line, 'employee_id' => $employeeId, 'errors' => [$roleError]];
                continue;
            }
            $seenIds[$idKey] = true;
            if ($emailKey !== null) {
                $seenEmails[$emailKey] = true;
            }

            $valid[] = [
                'line' => $line,
                'attributes' => [
                    'employee_id' => $employeeId,
                    'name' => $data['name'],
                    'email' => ($data['email'] ?? '') !== '' ? $data['email'] : null,
                    'designation' => ($data['designation'] ?? '') !== '' ? $data['designation'] : null,
                    'department_id' => $department?->id,
                    'shift_id' => $shift?->id,
                    'role' => $role,
                    'joining_date' => $joiningDate?->toDateString(),
                    'date_of_birth' => $dob?->toDateString(),
                    'category' => ($data['category'] ?? '') !== '' ? $data['category'] : null,
                    'campus' => ($data['campus'] ?? '') !== '' ? $data['campus'] : 'CFD Campus',
                    'specialization' => ($data['specialization'] ?? '') !== '' ? $data['specialization'] : null,
                    'is_active' => $isActive,
                ],
            ];
        }

        return ['valid' => $valid, 'invalid' => $invalid, 'skipped' => $skipped];
    }

    /** Strict Y-m-d date, or null when blank; appends an error when malformed. */
    protected static function parseDate(string $value, string $field, array &$errors): ?Carbon
    {
        if ($value === '') {
            return null;
        }
        try {
            $date = Carbon::createFromFormat('Y-m-d', $value);
        } catch (\Throwable) {
            $date = false;
        }
        if ($date === false || $date->format('Y-m-d') !== $value) {
            $errors[] = $field.' must be a date in YYYY-MM-DD format.';
            return null;
        }

        return $date->startOfDay();
    }

    /** yes/1/true/active → true; no/0/false/inactive → false; blank → true. */
    protected static function parseActive(string $value, array &$errors): bool
    {
        $v = mb_strtolower(trim($value));
        if ($v === '' || in_array($v, ['yes', '1', 'true', 'active'], true)) {
            return true;
        }
        if (in_array($v, ['no', '0', 'false', 'inactive'], true)) {
            return false;
        }
        $errors[] = 'is_active must be yes or no.';
        return true;
    }
}
