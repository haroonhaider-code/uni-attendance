<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Support\CsvSanitizer;
use Illuminate\Http\Request;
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
            'users' => User::orderBy('name')->get(['id', 'name']),
            'recordTypes' => $this->recordTypeOptions(),
            'employeeNames' => $this->employeeNamesFor($logs->getCollection()),
            'filters' => $filters,
        ]);
    }

    /**
     * CSV export of the same filtered audit trail (Haroon 2026-12-04).
     * Same gate as the viewer (admin / HR / IT only), same filters as
     * the on-screen list. Streamed in chunks and capped at 10,000 rows
     * so a huge log cannot exhaust memory on the laptop.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        Gate::authorize('view-audit-log');

        $filters = $this->validatedFilters($request);
        $employeeNames = $this->employeeNamesForQuery($this->filteredQuery($filters));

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
                        // are all attacker-influenceable text — a
                        // value starting with = + - @ (or tab/CR)
                        // would execute as a formula when the CSV is
                        // opened in a spreadsheet. CsvSanitizer
                        // prefixes such cells with a single quote.
                        // (The header row above is static literals
                        // and needs no sanitizing.)
                        fputcsv($out, CsvSanitizer::sanitizeRow([
                            $log->created_at ? $log->created_at->format('d M Y, h:i A') : '—',
                            $log->user?->name ?? '—',
                            $log->action,
                            $this->recordLabel($log, $employeeNames),
                            self::formatChanges($log->old_values, $log->new_values),
                            $log->ip_address ?? '—',
                        ]));
                    }
                });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * One place for the filter rules + the filtered query, shared by the
     * viewer and the CSV export — the two can never drift apart.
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
        return AuditLog::query()
            // Round 3 (Team 2 P2): deterministic ordering — latest() alone
            // (created_at DESC) is unstable when several rows share the same
            // created_at second, so a row could appear on two pages (or
            // vanish between them) while paging. created_at DESC, id DESC
            // is stable. (Ordering is applied by the callers; this builder
            // only carries the filters.)
            ->when(! empty($filters['action']), fn ($q) => $q->where('action', $filters['action']))
            ->when(! empty($filters['user_id']), fn ($q) => $q->where('user_id', $filters['user_id']))
            ->when(! empty($filters['date']), fn ($q) => $q->whereDate('created_at', $filters['date']))
            ->when(! empty($filters['date_from']), fn ($q) => $q->whereDate('created_at', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($q) => $q->whereDate('created_at', '<=', $filters['date_to']))
            ->when(! empty($filters['record_type']), fn ($q) => $q->where('auditable_type', $filters['record_type']));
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
            return '—';
        }

        $label = class_basename($log->auditable_type).' #'.$log->auditable_id;

        if ($log->auditable_type === Employee::class && isset($employeeNames[(int) $log->auditable_id])) {
            $label .= ' ('.$employeeNames[(int) $log->auditable_id].')';
        }

        return $label;
    }

    /**
     * Same old → new diff as the view renders, flattened for CSV:
     * "status: pending → approved; decided_by: — → 3". Empty when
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

        return $parts === [] ? '—' : implode('; ', $parts);
    }

    protected static function formatValue($value): string
    {
        if ($value === null) {
            return '—';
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
