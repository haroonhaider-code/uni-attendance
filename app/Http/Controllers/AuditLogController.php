<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    /**
     * Append-only audit log viewer with filters (Admin fix, role
     * testing 2026-12-03 — the list had no what-changed detail and no
     * filters). Filters: action (exact), user, date. The what-changed
     * detail is rendered in the view from old_values/new_values
     * (health fields reason/decision_note are already masked to
     * '[redacted]' by AuditLog::record()).
     */
    public function index(Request $request)
    {
        Gate::authorize('view-audit-log');

        $filters = $request->validate([
            'action' => 'nullable|string|max:255',
            'user_id' => 'nullable|integer|exists:users,id',
            'date' => 'nullable|date_format:Y-m-d',
        ]);

        // Round 3 (Team 2 P2): deterministic ordering — latest() alone
        // (created_at DESC) is unstable when several rows share the same
        // created_at second, so a row could appear on two pages (or
        // vanish between them) while paging. created_at DESC, id DESC
        // is stable.
        $logs = AuditLog::with('user')
            ->when(! empty($filters['action']), fn ($q) => $q->where('action', $filters['action']))
            ->when(! empty($filters['user_id']), fn ($q) => $q->where('user_id', $filters['user_id']))
            ->when(! empty($filters['date']), fn ($q) => $q->whereDate('created_at', $filters['date']))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('audit-logs.index', [
            'logs' => $logs,
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action'),
            'users' => User::orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }
}
