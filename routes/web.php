<?php

use App\Http\Controllers\AttendancePunchController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\LeaveBalanceController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PunchCorrectionRequestController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ShiftController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::resource('employees', EmployeeController::class);
    Route::resource('departments', DepartmentController::class);
    Route::resource('shifts', ShiftController::class);
    Route::resource('devices', DeviceController::class);
    Route::resource('punches', AttendancePunchController::class)->only(['index', 'store']);
    // Punch correction requests (Round 5 P1 #17): missed-punch flow —
    // employee requests, admin approves (punches are created) or rejects.
    Route::resource('punch-corrections', PunchCorrectionRequestController::class)->only(['index', 'create', 'store']);
    Route::post('punch-corrections/{punchCorrection}/approve', [PunchCorrectionRequestController::class, 'approve'])->name('punch-corrections.approve');
    Route::post('punch-corrections/{punchCorrection}/reject', [PunchCorrectionRequestController::class, 'reject'])->name('punch-corrections.reject');
    Route::resource('leaves', LeaveController::class);
    // Leave decisions are separate actions (not a silent Edit flip):
    // approve sets status + decided_by/decided_at, reject requires a note.
    Route::post('leaves/{leave}/approve', [LeaveController::class, 'approve'])->name('leaves.approve');
    Route::post('leaves/{leave}/reject', [LeaveController::class, 'reject'])->name('leaves.reject');
    // Cancel a leave (Round 4 P0 #3): pending — owner or approver; approved — approver only, never the owner, mandatory note; rejected/cancelled are final.
    Route::post('leaves/{leave}/cancel', [LeaveController::class, 'cancel'])->name('leaves.cancel');
    // Leave entitlements (HR/admin): adjust entitled days per employee/type/year.
    Route::get('leave-balances', [LeaveBalanceController::class, 'index'])->name('leave-balances.index');
    // Create a missing balance row (POST only — the index GET never writes).
    Route::post('leave-balances', [LeaveBalanceController::class, 'store'])->name('leave-balances.store');
    Route::patch('leave-balances/{leaveBalance}', [LeaveBalanceController::class, 'update'])->name('leave-balances.update');
    // Monthly attendance report (payroll) + CSV export.
    Route::get('reports/monthly', [ReportController::class, 'monthly'])->name('reports.monthly');
    Route::get('reports/monthly.csv', [ReportController::class, 'exportCsv'])->name('reports.monthly.csv');
    // Backups (IT + admin only, read-only list + download; no delete).
    Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
    Route::get('backups/{file}/download', [BackupController::class, 'download'])->name('backups.download');
    // Append-only audit log viewer (no create/update/delete routes).
    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
