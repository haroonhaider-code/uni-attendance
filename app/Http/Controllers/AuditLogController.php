<?php
// Audit trail dikhane aur CSV export karne ka controller — kaun, kya, kab.
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use App\Support\CsvSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;
/**
 * Audit trail dikhane aur CSV export karne ka controller — kaun, kya, kab.
 * Sirf dekhna aur export karna; edit/delete ka koi route nahi — audit kabhi badla nahi jata.
 */
class AuditLogController extends Controller
{
    /**
     * Audit trail — sirf dekhne aur export karne ke liye (Audit Trail report, Haroon 2026-12-04):
     * kis ne kis record ke saath kya kiya, purana → naya, aur kab. Entries app se
     * kabhi edit ya delete nahi hoti — delete/edit ka koi route hi nahi hai.
     *
     * Filters: action (exact), user, aik date (purani wajah se abhi bhi hai),
     * date range (date_from / date_to), record type (Employee, Leave,
     * Device, User, ...). CSV export mein WOHI filters lagte hain, taake
     * download ki gayi report screen par dikh rahi list se hamesha mile.
     * Sehat se jure fields reason/decision_note AuditLog::record() mein
     * pehle se '[redacted]' kar diye jate hain.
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
     * Ussi filtered audit trail ka CSV export (Haroon 2026-12-04). Wahi gate (sirf admin / HR / IT),
     * wahi filters jo screen par hain. Chunks mein stream hota hai aur 10,000 rows ki had hai,
     * taake bara log laptop ki memory khatam na kare. TODO: CSV formula-injection ka khatra —
     * koi value '=' ya '+' se shuru ho to Excel usay formula samajh sakta hai; yahan koi escaping nahi.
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
     * Filter ke rules aik hi jagah hain — viewer aur CSV export dono yahi istemal karte hain,
     * taake dono kabhi alag na ho jayen.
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

    /**
     * Filters lagakar audit log ki query banata hai — viewer aur CSV export dono yahi istemal karte hain.
     */
    protected function filteredQuery(array $filters)
    {
        return AuditLog::query()
            // Tartib hamesha aik jaisi rakhi jati hai: sirf created_at DESC kafi nahi,
            // kyun ke aik hi second mein kayi rows ban sakti hain aur paging karte waqt
            // aik row do pages par aa sakti hai ya ghayab ho sakti hai. Is liye
            // created_at DESC, id DESC istemal hoti hai — yeh stable hai.
            // (Ordering callers lagate hain; yeh builder sirf filters lagata hai.)
            // Yeh dono orderBy index() aur exportCsv() mein lagaye jate hain.
            ->when(! empty($filters['action']), fn ($q) => $q->where('action', $filters['action']))
            ->when(! empty($filters['user_id']), fn ($q) => $q->where('user_id', $filters['user_id']))
            ->when(! empty($filters['date']), fn ($q) => $q->whereDate('created_at', $filters['date']))
            ->when(! empty($filters['date_from']), fn ($q) => $q->whereDate('created_at', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($q) => $q->whereDate('created_at', '<=', $filters['date_to']))
            ->when(! empty($filters['record_type']), fn ($q) => $q->where('auditable_type', $filters['record_type']));
    }

    /**
     * Record-type filter ke options: log mein asal mein maujood types
     * (value mein poora class name, label mein chhota naam).
     * Yeh list log se banti hai, hard-coded nahi hai.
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
     * Employee wali rows ke liye naam nikalta hai, taake trail mein
     * "Employee #12 (Haroon Haider)" likha ho, sirf id nahi. Poore page
     * ya export ke liye aik query hoti hai — har row ke liye alag nahi.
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

    /**
     * Export ke liye Employee wali rows ke naam nikalta hai — aik query, har row ke liye alag nahi.
     */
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

    /**
     * Audit row ke liye record ka label banata hai, jaise "Employee #12 (Haroon Haider)".
     */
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
     * Wahi purana → naya farq jo view dikhata hai, CSV ke liye aik line mein:
     * "status: pending → approved; decided_by: — → 3". Kuch na badla ho
     * to khali rehta hai (jaise sirf login wali entry).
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

    /**
     * Audit ki value ko CSV ke liye text mein badalta hai — null '—', bool 'yes'/'no', array JSON.
     */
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
