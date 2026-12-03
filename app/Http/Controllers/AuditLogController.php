<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    // IT fix (Role Testing): 'view-audit-log' is now admin OR hr OR it.
    // Read-only for everyone: there is no create/update/delete route for
    // audit logs, and this controller has only index() — HR/IT can view,
    // nobody can edit or delete entries through the app.
    public function index()
    {
        Gate::authorize('view-audit-log');

        $logs = AuditLog::with('user')->latest()->paginate(50);

        return view('audit-logs.index', ['logs' => $logs]);
    }
}
