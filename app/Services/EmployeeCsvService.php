<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Support\CsvSanitizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * CSV employee import / export (Haroon, 2026-12-06 - company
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
 *   twice in the same file) are SKIPPED and reported - NEVER
 *   silently overwritten. A skipped row is not an error: it just
 *   does not change anything.
 * - Import creates EMPLOYEE records only - never login Users, never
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

    /** Max upload size (KB) - 2 MB is plenty for a few thousand rows. */
    public const MAX_KILOBYTES = 2048;

    /** The template file: the header row only (no sample rows - a sample would be imported if the user forgot to delete it). */
    public static function templateCsv(): string
    {
        return self::toCsv([self::COLUMNS]);
    }

    /** One CSV document from rows of values (fputcsv escaping). */
    public static function toCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            // Q7 (security audit 2026-12-08): har row yahan se
            // sanitize hoti hai, taake koi bhi future caller bhi
            // mehfooz rahe. exportRows() bhi sanitize karta hai,
            // dohra sanitize be-asar hai (quote ek hi dafa lagta
            // hai), is liye dono jagah likhna ghalat nahi.
            fputcsv($handle, CsvSanitizer::sanitizeRow($row));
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
            // Q7 (security audit 2026-12-08): ek hi sanitizer
            // (CsvSanitizer) poori row par. Purana escapeFormula()
            // sirf " \t" trim karta tha aur `\r=...` jaisi value
            // nikal jati thi, is liye woh hata diya gaya.
            $rows[] = CsvSanitizer::sanitizeRow([
                (string) $employee->employee_id,
                (string) $employee->name,
                (string) ($employee->email ?? ''),
                (string) ($employee->designation ?? ''),
                (string) ($employee->department?->name ?? ''),
                (string) ($employee->shift?->name ?? ''),
                (string) ($employee->role ?? 'employee'),
                $employee->joining_date ? $employee->joining_date->format('Y-m-d') : '',
                $employee->date_of_birth ? $employee->date_of_birth->format('Y-m-d') : '',
                (string) ($employee->category ?? ''),
                (string) ($employee->campus ?? ''),
                (string) ($employee->specialization ?? ''),
                $employee->is_active ? 'yes' : 'no',
            ]);
        }

        return $rows;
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
        // Team 2 (2026-12-12): asal CSV parser (fgetcsv) istemal karo,
        // line-by-line split nahi. Quoted field ke andar newline ho
        // (Excel se aata hai) to purana split us ek row ko do kharab
        // rows bana deta tha. Khali lines skip hoti hain, line number
        // record number hai (header = 1).
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $contents);
        rewind($handle);
        $records = [];
        while (($record = fgetcsv($handle)) !== false) {
            if ($record === [null] || (count($record) === 1 && trim((string) $record[0]) === '')) {
                continue;
            }
            $records[] = array_map(fn ($v) => (string) ($v ?? ''), $record);
        }
        fclose($handle);

        if ($records === []) {
            return ['error' => 'The file is empty - it must have the header row and at least one employee row.'];
        }

        $header = array_map('trim', array_shift($records));
        if ($header !== self::COLUMNS) {
            return ['error' => 'The header row must be exactly: '.implode(', ', self::COLUMNS).'.'];
        }

        $rows = [];
        foreach ($records as $index => $values) {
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
     *   valid   - rows ready to create [['line' => n, 'attributes' => [...]]]
     *   invalid - rows that cannot be imported [['line' => n, 'employee_id' => ..., 'errors' => [...]]]
     *   skipped - duplicates [['line' => n, 'employee_id' => ..., 'reason' => '...']]
     *
     * $allowDepartmentManager is true only when the importer is a
     * super_admin (the controller passes it from the acting login).
     * A plain admin importing a department_manager row gets that row
     * rejected, never created - a Head must be made by a super_admin.
     * $actor is the importing login (null = old direct call): a
     * non-admin importer never sets Status - rows they import are
     * always Active, same as the Add Employee form. Role bhi nahi -
     * rows are always plain Employee (Haroon, 2026-12-08).
     */
    public static function validateRows(array $rows, bool $allowDepartmentManager = false, ?User $actor = null): array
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
            // HR full responsibilities (Haroon, 2026-12-07): HR adds
            // records but never sets Status - a row HR imports is
            // always Active, same as the Add Employee form
            // (EmployeeController::store forces it too).
            if ($actor !== null && ! $actor->isAdmin()) {
                $isActive = true;
            }
            // Role bhi HR nahi badalti (Haroon, 2026-12-08): HR ki
            // import ki row hamesha plain Employee hoti hai - HR ya
            // IT row sirf admin import kar sakta hai. Yeh Add
            // Employee form wala force hi hai (store() bhi aisa
            // karta hai); admin / super_admin / department_manager
            // ki rok neeche M-2 rule mein alag se hai.
            if ($actor !== null && ! $actor->isAdmin()) {
                $role = 'employee';
            }

            if ($errors !== []) {
                $invalid[] = ['line' => $line, 'employee_id' => $employeeId, 'errors' => $errors];
                continue;
            }

            // Duplicates: existing record, or twice in this file.
            // Skipped + reported - never overwritten.
            $idKey = mb_strtolower($employeeId);
            $emailKey = ($data['email'] ?? '') !== '' ? mb_strtolower($data['email']) : null;
            if (in_array($idKey, $existingIds, true) || isset($seenIds[$idKey])) {
                $skipped[] = ['line' => $line, 'employee_id' => $employeeId, 'name' => $data['name'] ?? '', 'reason' => 'employee_id already exists - skipped, existing record unchanged.'];
                continue;
            }
            if ($emailKey !== null && (in_array($emailKey, $existingEmails, true) || isset($seenEmails[$emailKey]))) {
                $skipped[] = ['line' => $line, 'employee_id' => $employeeId, 'name' => $data['name'] ?? '', 'reason' => 'email already exists - skipped, existing record unchanged.'];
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

    /**
     * Bulk update validation (Haroon, 2026-12-07, "haan, bana do"):
     * update mode ke rows. Add mode se farq:
     * - match employee_id se hota hai; unknown ID skip hoti hai, kabhi
     *   create nahi hoti;
     * - blank field purani value rehne deta hai, kabhi clear nahi karta;
     * - employee_id khud kabhi change nahi hota (yeh match key hai);
     * - is_active yahan se change nahi hota, deactivation ke side
     *   effects (leaver checklist, login demote) single-employee form
     *   ke hain, CSV ke nahi. Barabar value ho to row chup-chap
     *   guzar jati hai (export phir import round-trip na toote);
     * - leave balances ko haath nahi lagta.
     *
     * Returns: valid (rows ready to update, har row mein 'changes',
     * old value se new value, preview ke liye), invalid, skipped.
     * M-2 role rules wahi hain jo add mode mein hain, lekin sirf jab
     * role waqai badle, barabar role par rule nahi lagta (round-trip).
     * Last admin / last super_admin ki role hatana invalid hai, aur
     * apni record khud demote karna bhi (controller jaisa).
     */
    public static function validateUpdateRows(array $rows, bool $allowDepartmentManager = false, ?User $actor = null): array
    {
        $departments = Department::orderBy('name')->get()->keyBy(fn ($d) => mb_strtolower(trim($d->name)));
        $shifts = Shift::orderBy('name')->get()->keyBy(fn ($s) => mb_strtolower(trim($s->name)));

        // Last-admin guard (controller jaisa): file mein do rows bhi
        // aakhri admin ko hatayein to doosri row invalid ho, count
        // file ke andar hi ghat-ta hai.
        [$adminsLeft, $supersLeft] = self::effectiveAdminCounts();

        $valid = [];
        $invalid = [];
        $skipped = [];
        $seenIds = [];

        foreach ($rows as $row) {
            $line = $row['line'];
            $data = $row['data'];
            $employeeId = trim((string) ($data['employee_id'] ?? ''));
            $errors = $row['errors'];

            if ($data === []) {
                $invalid[] = ['line' => $line, 'employee_id' => '', 'errors' => $errors];
                continue;
            }

            if ($employeeId === '') {
                $errors[] = 'employee_id is required.';
                $invalid[] = ['line' => $line, 'employee_id' => '', 'errors' => $errors];
                continue;
            }

            $idKey = mb_strtolower($employeeId);
            if (isset($seenIds[$idKey])) {
                $skipped[] = ['line' => $line, 'employee_id' => $employeeId, 'name' => $data['name'] ?? '', 'reason' => 'Duplicate row in this file'];
                continue;
            }
            $seenIds[$idKey] = true;

            $employee = Employee::whereRaw('LOWER(TRIM(employee_id)) = ?', [$idKey])->first();
            if ($employee === null) {
                $skipped[] = ['line' => $line, 'employee_id' => $employeeId, 'name' => $data['name'] ?? '', 'reason' => 'Unknown employee ID'];
                continue;
            }

            // Team 2 (2026-12-15): admin/super_admin role wala
            // record CSV se sirf super_admin chher sakta hai. Form
            // par canEditEmployee() HR/plain-admin ko rokta hai,
            // lekin CSV update wohi kaam bina rok ke kar deti thi:
            // HR super_admin ka email badal sakta tha aur plain
            // admin super_admin ko demote kar sakta tha. Role
            // employee par ho ya linked login par, dono gine jate
            // hain. Yeh sirf is row ko invalid karta hai, baaki
            // rows pehle ki tarah chalti hain.
            $holdsAdminRole = in_array($employee->role, ['admin', 'super_admin'], true)
                || in_array($employee->user?->role, ['admin', 'super_admin'], true);
            if ($holdsAdminRole && $actor !== null && ! $actor->isSuperAdmin()) {
                $errors[] = 'Only a super_admin can change an admin or super_admin record here. Use the employee form.';
                $invalid[] = ['line' => $line, 'employee_id' => $employeeId, 'errors' => $errors];
                continue;
            }

            // Email: blank = keep; warna valid + kisi aur ka na ho.
            $email = trim((string) ($data['email'] ?? ''));
            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'email is not a valid email address.';
            }
            if ($email !== '' && $email !== $employee->email) {
                $taken = Employee::whereRaw('LOWER(email) = ?', [mb_strtolower($email)])
                    ->where('id', '!=', $employee->id)->exists();
                if ($taken) {
                    $errors[] = 'email is already used by another employee.';
                }
            }

            // Department / shift: blank = keep; warna naam se milna chahiye.
            $department = null;
            if (($data['department'] ?? '') !== '') {
                $department = $departments->get(mb_strtolower(trim((string) $data['department'])));
                if (! $department) {
                    $errors[] = 'department "'.$data['department'].'" does not exist.';
                }
            }
            $shift = null;
            if (($data['shift'] ?? '') !== '') {
                $shift = $shifts->get(mb_strtolower(trim((string) $data['shift'])));
                if (! $shift) {
                    $errors[] = 'shift "'.$data['shift'].'" does not exist.';
                }
            }

            // Dates: blank = keep; warna Y-m-d + range check.
            $joiningDate = null;
            if (($data['joining_date'] ?? '') !== '') {
                $joiningDate = self::parseDate($data['joining_date'], 'joining_date', $errors);
                if ($joiningDate !== null && $joiningDate->isFuture()) {
                    $errors[] = 'joining_date cannot be in the future.';
                }
            }
            $dob = null;
            if (($data['date_of_birth'] ?? '') !== '') {
                $dob = self::parseDate($data['date_of_birth'], 'date_of_birth', $errors);
                if ($dob !== null && ! $dob->isBefore(Carbon::today())) {
                    $errors[] = 'date_of_birth must be before today.';
                }
            }

            if (($data['category'] ?? '') !== '' && ! in_array($data['category'], ['Faculty', 'Staff'], true)) {
                $errors[] = 'category must be Faculty or Staff.';
            }

            // is_active: barabar value ho to theek, badalna ho to mana.
            // Deactivation form se hoti hai, CSV se nahi. Galat value
            // par sirf parse error aata hai, doosra nahi.
            $activeValue = trim((string) ($data['is_active'] ?? ''));
            if ($activeValue !== '') {
                $errorsBefore = count($errors);
                $parsedActive = self::parseActive($activeValue, $errors);
                if (count($errors) === $errorsBefore && $parsedActive !== (bool) $employee->is_active) {
                    $errors[] = 'is_active cannot be changed here. Use the employee form.';
                }
            }

            // Role: blank ya barabar = keep (M-2 tab nahi lagta);
            // badle to M-2 rules.
            $role = trim((string) ($data['role'] ?? ''));
            $roleChanges = $role !== '' && $role !== $employee->role;
            if ($roleChanges) {
                // HR full responsibilities (Haroon, 2026-12-07): only
                // an admin changes a Role through a CSV update - HR
                // edits working fields only, same as the Edit Employee
                // form (EmployeeController::update forces role back
                // for non-admins). A row that tries it is invalid,
                // never applied.
                if ($actor !== null && ! $actor->isAdmin()) {
                    $errors[] = 'Only an admin can change a role here. Use the employee form.';
                }
                $roleError = null;
                if (! in_array($role, self::ROLES, true)) {
                    $roleError = 'role must be one of: '.implode(', ', self::ROLES).'.';
                } elseif (in_array($role, ['admin', 'super_admin'], true)) {
                    $roleError = 'role '.$role.' cannot be imported - admin logins are standalone and are created by a super_admin, never from a CSV file.';
                } elseif ($role === 'department_manager' && ! $allowDepartmentManager) {
                    $roleError = 'role department_manager can only be imported by a super_admin.';
                }
                if ($roleError !== null) {
                    $errors[] = $roleError;
                }

                // Department Head ko department chahiye (controller
                // jaisa fail-closed).
                $newDepartmentId = $department?->id ?? $employee->department_id;
                if ($role === 'department_manager' && $newDepartmentId === null) {
                    $errors[] = 'A Department Head must belong to a department.';
                }

                // Last admin / super_admin guard: role hatne par
                // count check karo, file ke andar count ghat-ta hai.
                // Count demotion se PEHLE ka hai (controller jaisa):
                // 1 bacha ho to hatana mana, 2 hon to ek hat sakta hai.
                $linkedUser = $employee->user;
                $isEffectiveAdmin = in_array($employee->role, ['admin', 'super_admin'], true)
                    || ($linkedUser !== null && in_array($linkedUser->role, ['admin', 'super_admin'], true));
                $isEffectiveSuper = $employee->role === 'super_admin'
                    || ($linkedUser !== null && $linkedUser->role === 'super_admin');
                if ($isEffectiveSuper && $supersLeft <= 1) {
                    $errors[] = 'Cannot remove the last super_admin role. Make someone else a super_admin first.';
                } elseif ($isEffectiveAdmin && $adminsLeft <= 1) {
                    $errors[] = 'Cannot remove the last admin role. Make someone else an admin first.';
                } elseif ($isEffectiveAdmin && $actor !== null && $linkedUser !== null
                    && (int) $linkedUser->id === (int) $actor->id) {
                    // Apni record khud demote nahi kar sakte, doosra
                    // admin kare (controller jaisa).
                    $errors[] = 'You cannot change your own admin role. Ask another admin to do it.';
                }
            }

            if ($errors !== []) {
                $invalid[] = ['line' => $line, 'employee_id' => $employeeId, 'errors' => $errors];
                continue;
            }

            // Sirf badli hui fields, blank kabhi attributes mein nahi aata.
            $attributes = [];
            $changes = [];
            $fmtDate = fn ($value) => $value === null ? '-' : Carbon::parse($value)->format('Y-m-d');
            $fmtText = fn ($value) => ($value === null || $value === '') ? '-' : (string) $value;

            if (($data['name'] ?? '') !== '' && $data['name'] !== $employee->name) {
                $attributes['name'] = $data['name'];
                $changes[] = ['field' => 'Name', 'old' => $fmtText($employee->name), 'new' => $fmtText($data['name'])];
            }
            if ($email !== '' && $email !== $employee->email) {
                $attributes['email'] = $email;
                $changes[] = ['field' => 'Email', 'old' => $fmtText($employee->email), 'new' => $fmtText($email)];
            }
            if (($data['designation'] ?? '') !== '' && $data['designation'] !== $employee->designation) {
                $attributes['designation'] = $data['designation'];
                $changes[] = ['field' => 'Designation', 'old' => $fmtText($employee->designation), 'new' => $fmtText($data['designation'])];
            }
            if ($department !== null && (int) $department->id !== (int) $employee->department_id) {
                $attributes['department_id'] = $department->id;
                $changes[] = ['field' => 'Department', 'old' => $fmtText($employee->department?->name), 'new' => $fmtText($department->name)];
            }
            if ($shift !== null && (int) $shift->id !== (int) $employee->shift_id) {
                $attributes['shift_id'] = $shift->id;
                $changes[] = ['field' => 'Shift', 'old' => $fmtText($employee->shift?->name), 'new' => $fmtText($shift->name)];
            }
            if ($roleChanges) {
                $attributes['role'] = $role;
                $changes[] = ['field' => 'Role', 'old' => $fmtText($employee->role), 'new' => $fmtText($role)];
            }
            if ($joiningDate !== null && $joiningDate->toDateString() !== $fmtDate($employee->joining_date)) {
                $attributes['joining_date'] = $joiningDate->toDateString();
                $changes[] = ['field' => 'Joining date', 'old' => $fmtDate($employee->joining_date), 'new' => $joiningDate->toDateString()];
            }
            if ($dob !== null && $dob->toDateString() !== $fmtDate($employee->date_of_birth)) {
                $attributes['date_of_birth'] = $dob->toDateString();
                $changes[] = ['field' => 'Date of birth', 'old' => $fmtDate($employee->date_of_birth), 'new' => $dob->toDateString()];
            }
            if (($data['category'] ?? '') !== '' && $data['category'] !== $employee->category) {
                $attributes['category'] = $data['category'];
                $changes[] = ['field' => 'Category', 'old' => $fmtText($employee->category), 'new' => $fmtText($data['category'])];
            }
            if (($data['campus'] ?? '') !== '' && $data['campus'] !== $employee->campus) {
                $attributes['campus'] = $data['campus'];
                $changes[] = ['field' => 'Campus', 'old' => $fmtText($employee->campus), 'new' => $fmtText($data['campus'])];
            }
            if (($data['specialization'] ?? '') !== '' && $data['specialization'] !== $employee->specialization) {
                $attributes['specialization'] = $data['specialization'];
                $changes[] = ['field' => 'Specialization', 'old' => $fmtText($employee->specialization), 'new' => $fmtText($data['specialization'])];
            }

            // Kuch badla hi nahi, row skip, error nahi.
            if ($changes === []) {
                $skipped[] = ['line' => $line, 'employee_id' => $employeeId, 'name' => $employee->name, 'reason' => 'No changes'];
                continue;
            }

            // Role hatne par count ghat-ta hai (agli rows ke guard ke liye).
            if ($roleChanges) {
                $linkedUser = $employee->user;
                $wasSuper = $employee->role === 'super_admin'
                    || ($linkedUser !== null && $linkedUser->role === 'super_admin');
                $wasAdmin = in_array($employee->role, ['admin', 'super_admin'], true)
                    || ($linkedUser !== null && in_array($linkedUser->role, ['admin', 'super_admin'], true));
                if ($wasSuper) {
                    $supersLeft--;
                    $adminsLeft--;
                } elseif ($wasAdmin) {
                    $adminsLeft--;
                }
            }

            $valid[] = [
                'line' => $line,
                'employee_id' => $employeeId,
                'name' => $employee->name,
                'employee' => $employee,
                'attributes' => $attributes,
                'changes' => $changes,
            ];
        }

        return ['valid' => $valid, 'invalid' => $invalid, 'skipped' => $skipped];
    }

    /**
     * DISTINCT effective admin/super_admin holders: Employee.role ya
     * linked User.role. Bina link ke standalone logins yahan NAHI
     * gine jate (controller se sakht): CSV file sirf employee
     * records badalti hai, is liye aakhri employee-held admin ko
     * file se hatana mana hai, chahe koi standalone super_admin
     * login maujood ho. Warna guard kabhi nahi lagta, kyun ke import
     * karne wala actor khud hi admin hota hai.
     */
    protected static function effectiveAdminCounts(): array
    {
        $employeeIds = Employee::whereIn('role', ['admin', 'super_admin'])->pluck('id');
        $userEmployeeIds = User::whereIn('role', ['admin', 'super_admin'])->whereNotNull('employee_id')->pluck('employee_id');
        $admins = $employeeIds->merge($userEmployeeIds)->unique()->count();

        $superEmployeeIds = Employee::where('role', 'super_admin')->pluck('id');
        $superUserEmployeeIds = User::where('role', 'super_admin')->whereNotNull('employee_id')->pluck('employee_id');
        $supers = $superEmployeeIds->merge($superUserEmployeeIds)->unique()->count();

        return [$admins, $supers];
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
