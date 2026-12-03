<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Gate;

class AuditLogController extends Controller
{
    public function index()
    {
        Gate::authorize('view-audit-log');

        $logs = AuditLog::with('user')->latest()->paginate(50);

        return view('audit-logs.index', ['logs' => $logs]);
    }
}
