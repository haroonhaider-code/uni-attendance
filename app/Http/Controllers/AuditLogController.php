<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Support\CsvSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    /**
     * Append-only audit trail (Audit Trail report, Haroon 2026-12-04):
     * who did what to which record, old → new, and when. Entries are
     * never edited or deleted from the app.
     *
     * Filters: action (exact), user, single date (kept for back-compat),
     * date range (date_from / date_to), record type (Employee, Leave,
     * Device, User, ...). CSV export applies the SAME filters, so the
     * downloaded report always matches what is on screen. Health fields
     * reason/decision_note are already masked to '[redacted]' by
     * AuditLog::record().
     *
     * Scope (H-4 fix, review 2026-12-07): Admin/HR/IT see the whole
     * trail; a Head sees only their own department(s); anyone else
     * sees only rows about themselves. The scope lives in
     * filteredQuery(), so the viewer and the CSV export share it.
     */
    public function index(Request $request)
    {
        Gate::authorize('view-audit-log');

        $filters = $this->validatedFilters($request);

        $logs = $this->filteredQuery($filters)
            ->with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('audit-logs.index', [
            'logs' => $logs,
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action'),
            'users' => $this->viewerUserList(),
            'recordTypes' => $this->recordTypeOptions(),
            'employeeNames' => $this->employeeNamesFor($logs->getCollection()),
            'filters' => $filters,
        ]);
    }

    /**
     * CSV export of the same filtered audit trail (Haroon 2026-12-04).
     * Same gate as the viewer, same scope as the viewer, same filters
     * as the on-screen list. Streamed in chunks and capped at 10,000 rows
     * so a huge log cannot exhaust memory on the laptop.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        Gate::authorize('view-audit-log');

        $filters = $this->validatedFilters($request);
        $employeeNames = $this->employeeNamesForQuery($this->filteredQuery($filters));

        // M-14a fix (review 2026-12-07): the export itself is
        // audited, like payroll.exported - who exported which slice
        // of the trail, so a leaked CSV is traceable. The audit
        // lands BEFORE the download starts, never after (a
        // cancelled download would otherwise leave no trace).
        // Note: this row is itself the newest trail row, so it may
        // appear as the first line of the exported CSV.
        AuditLog::record('audit-log.exported', null, null, [
            'action' => $filters['action'] ?? null,
            'user_id' => $filters['user_id'] ?? null,
            'date' => $filters['date'] ?? null,
            'date_from' => $filters['date_from'] ?? null,
            'date_to' => $filters['date_to'] ?? null,
            'record_type' => $filters['record_type'] ?? null,
            'rows' => (clone $this->filteredQuery($filters))->count(),
        ]);

        $filename = 'audit-trail-'.now()->format('Y-m-d_Hi').'.csv';

        return response()->streamDownload(function () use ($filters, $employeeNames) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['When', 'User', 'Action', 'Record', 'What changed (old -> new)', 'IP']);

            $count = 0;
            $this->filteredQuery($filters)
                ->with('user')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->chunk(500, function ($logs) use ($out, $employeeNames, &$count) {
                    foreach ($logs as $log) {
                        if ($count >= 10000) {
                            return false;
                        }
                        $count++;
                        // CSV injection defence (2026-12-05): user,
                        // action, record label, change diff and IP
                        // are all attacker-influenceable text - a
                        // value starting with = + - @ (or tab/CR)
                        // would execute as a formula when the CSV is
                        // opened in a spreadsheet. CsvSanitizer
                        // prefixes such cells with a single quote.
                        // (The header row above is static literals
                        // and needs no sanitizing.)
                        fputcsv($out, CsvSanitizer::sanitizeRow([
                            $log->created_at ? $log->created_at->format('d M Y, h:i A') : '-',
                            $log->user?->name ?? '-',
                            $log->action,
                            $this->recordLabel($log, $employeeNames),
                            self::formatChanges($log->old_values, $log->new_values),
                            $log->ip_address ?? '-',
                        ]));
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * One place for the filter rules + the filtered query, shared by the
     * viewer and the CSV export - the two can never drift apart.
     */
    protected function validatedFilters(Request $request): array
    {
        return $request->validate([
            'action' => 'nullable|string|max:255',
            'user_id' => 'nullable|integer|exists:users,id',
            'date' => 'nullable|date_format:Y-m-d',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d',
            'record_type' => 'nullable|string|max:255',
        ]);
    }

    protected function filteredQuery(array $filters)
    {
        $query = AuditLog::query();

        // H-4 fix (review 2026-12-07): the trail used to be UNSCOPED
        // - a Head / plain employee with the toggle read the whole
        // trail. Admin/HR/IT still see all (the gate already admits
        // them). A Head sees only their own department(s); anyone
        // else sees only rows about themselves. The scope applies
        // here, so the viewer AND the CSV export share it and can
        // never drift apart. This scope never grants anything - the
        // gate already ran.
        $this->applyViewerScope($query);

        return $query
            // Round 3 (Team 2 P2): deterministic ordering - latest() alone
            // (created_at DESC) is unstable when several rows share the same
            // created_at second, so a row could appear on two pages (or
            // vanish between them) while paging. created_at DESC, id DESC
            // is stable. (Ordering is applied by the callers; this builder
            // only carries the filters.)
            ->when(! empty($filters['action']), fn ($q) => $q->where('action', $filters['action']))
            ->when(! empty($filters['user_id']), fn ($q) => $q->where('user_id', $filters['user_id']))
            // Team 3 review 2026-12-15: whereDate() created_at par
            // date() function laga deta tha, jis se created_at index
            // istemal hi nahi hota tha aur audit table barhne par
            // har date filter poori table scan karta tha (200k rows
            // par measure: 13.2ms banam range wali query 0.15ms).
            // Range wali shakal wahi result deti hai aur index
            // istemal karti hai, dono DB (SQLite/PostgreSQL) par.
            // date_to wala din poora shamil hai: agle din se pehle.
            ->when(! empty($filters['date']), fn ($q) => $q
                ->where('created_at', '>=', $filters['date'].' 00:00:00')
                ->where('created_at', '<', date('Y-m-d', strtotime($filters['date'].' +1 day')).' 00:00:00'))
            ->when(! empty($filters['date_from']), fn ($q) => $q->where('created_at', '>=', $filters['date_from'].' 00:00:00'))
            ->when(! empty($filters['date_to']), fn ($q) => $q->where('created_at', '<', date('Y-m-d', strtotime($filters['date_to'].' +1 day')).' 00:00:00'))
            ->when(! empty($filters['record_type']), fn ($q) => $q->where('auditable_type', $filters['record_type']));
    }

    /**
     * The viewer's slice of the trail: 'all' (Admin/HR/IT),
     * 'department' (a Head: their own department(s)), or 'own'
     * (everyone else: only rows about themselves). One place, so
     * the list scope and the user-filter dropdown below agree.
     *
     * @return array{kind: string, departmentEmployeeIds: array<int>, departmentUserIds: array<int>, ownEmployeeId: int}
     */
    protected function viewerScope(): array
    {
        $user = auth()->user();
        $scope = ['kind' => 'own', 'departmentEmployeeIds' => [], 'departmentUserIds' => [], 'ownEmployeeId' => 0];

        if ($user->isAdmin() || $user->isHr() || $user->isIt()) {
            $scope['kind'] = 'all';

            return $scope;
        }

        if ($user->isDepartmentManager() || $user->hasActiveDelegation()) {
            $headDeptIds = $user->headDepartmentIds();
            $deptEmployeeIds = $headDeptIds === []
                ? []
                : Employee::whereIn('department_id', $headDeptIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $deptUserIds = $deptEmployeeIds === []
                ? []
                : User::whereIn('employee_id', $deptEmployeeIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
            // The Head themself: their own actions are in scope even
            // when their employee record sits in another department
            // (acting Head via delegation).
            $deptUserIds[] = (int) $user->id;
            $scope['kind'] = 'department';
            $scope['departmentEmployeeIds'] = $deptEmployeeIds;
            $scope['departmentUserIds'] = array_values(array_unique($deptUserIds));

            return $scope;
        }

        $scope['ownEmployeeId'] = $this->actorEmployeeId();

        return $scope;
    }

    /** Apply the viewer scope to an audit-log query builder. */
    protected function applyViewerScope($query): void
    {
        $scope = $this->viewerScope();
        if ($scope['kind'] === 'all') {
            return;
        }

        if ($scope['kind'] === 'department') {
            $deptUserIds = $scope['departmentUserIds'];
            $deptEmployeeIds = $scope['departmentEmployeeIds'];
            $query->where(function ($q) use ($deptUserIds, $deptEmployeeIds) {
                $q->whereIn('user_id', $deptUserIds)
                    ->orWhere(function ($q2) use ($deptEmployeeIds) {
                        $q2->where('auditable_type', Employee::class)
                            ->whereIn('auditable_id', $deptEmployeeIds === [] ? [-1] : $deptEmployeeIds);
                    });
            });

            return;
        }

        $ownEmployeeId = $scope['ownEmployeeId'];
        $ownUserId = (int) auth()->id();
        $query->where(function ($q) use ($ownUserId, $ownEmployeeId) {
            $q->where('user_id', $ownUserId)
                ->orWhere(function ($q2) use ($ownEmployeeId) {
                    $q2->where('auditable_type', Employee::class)
                        ->where('auditable_id', $ownEmployeeId > 0 ? $ownEmployeeId : -1);
                })
                ->orWhere(function ($q2) use ($ownUserId) {
                    $q2->where('auditable_type', User::class)
                        ->where('auditable_id', $ownUserId);
                });
        });
    }

    /**
     * The "User" filter dropdown, scoped like the rows - a Head
     * only ever sees users of their own department(s) there, an
     * own-row viewer only themself. Admin/HR/IT see everyone.
     * A name in the dropdown that can never match a row would be
     * a leak of who exists, so the list and the rows agree.
     */
    protected function viewerUserList()
    {
        $scope = $this->viewerScope();
        if ($scope['kind'] === 'all') {
            return User::orderBy('name')->get(['id', 'name']);
        }
        if ($scope['kind'] === 'department') {
            return User::whereIn('id', $scope['departmentUserIds'])
                ->orderBy('name')->get(['id', 'name']);
        }

        return User::where('id', auth()->id())->get(['id', 'name']);
    }

    /**
     * Who is acting, resolved the same way as
     * EmployeeController::actorEmployeeId() (Master Report 7,
     * Technical P1-1): the linked users.employee_id first (fresh
     * DB read, not the hydrated model), else the employee record
     * whose email matches the login's email. A login with neither
     * a link nor a matching record gets 0 and owns nothing (fail
     * closed). Used only for the own-row scope - it never grants
     * access by itself, the gate already ran.
     */
    protected function actorEmployeeId(): int
    {
        $linked = (int) (DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
        if ($linked > 0) {
            return $linked;
        }

        $email = auth()->user()?->email;

        return $email
            ? (int) (Employee::whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim($email))])->value('id') ?? 0)
            : 0;
    }

    /**
     * Record-type filter options: the distinct auditable types that
     * actually occur in the log (full class names as values, short
     * names as labels).
     */
    protected function recordTypeOptions(): array
    {
        return AuditLog::distinct()
            ->whereNotNull('auditable_type')
            ->orderBy('auditable_type')
            ->pluck('auditable_type')
            ->mapWithKeys(fn ($type) => [$type => class_basename($type)])
            ->all();
    }

    /**
     * Resolve employee names for Employee-type rows so the trail reads
     * "Employee #12 (Haroon Haider)" instead of a bare id. One query
     * per page / export, never one per row.
     */
    protected function employeeNamesFor($logs): array
    {
        $ids = collect($logs)
            ->where('auditable_type', Employee::class)
            ->map(fn ($log) => (int) $log->auditable_id)
            ->unique()
            ->values()
            ->all();

        return $ids === [] ? [] : Employee::whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    protected function employeeNamesForQuery($query): array
    {
        $ids = (clone $query)
            ->where('auditable_type', Employee::class)
            ->distinct()
            ->pluck('auditable_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $ids === [] ? [] : Employee::whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    protected function recordLabel(AuditLog $log, array $employeeNames): string
    {
        if (! $log->auditable_type) {
            return '-';
        }

        $label = class_basename($log->auditable_type).' #'.$log->auditable_id;

        if ($log->auditable_type === Employee::class && isset($employeeNames[(int) $log->auditable_id])) {
            $label .= ' ('.$employeeNames[(int) $log->auditable_id].')';
        }

        return $label;
    }

    /**
     * Same old → new diff as the view renders, flattened for CSV:
     * "status: pending → approved; decided_by: - → 3". Empty when
     * nothing changed (e.g. a pure login event).
     */
    protected static function formatChanges($old, $new): string
    {
        $old = is_array($old) ? $old : [];
        $new = is_array($new) ? $new : [];

        $parts = [];
        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
            if (($old[$key] ?? null) !== ($new[$key] ?? null)) {
                $parts[] = $key.': '.self::formatValue($old[$key] ?? null).' → '.self::formatValue($new[$key] ?? null);
            }
        }

        return $parts === [] ? '-' : implode('; ', $parts);
    }

    protected static function formatValue($value): string
    {
        if ($value === null) {
            return '-';
        }
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }
        if (is_array($value)) {
            return json_encode($value);
        }

        return (string) $value;
    }
}
