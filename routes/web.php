<?php

use App\Http\Controllers\AdmsPushController;
use App\Http\Controllers\ApprovalRequestController;
use App\Http\Controllers\AttendancePunchController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DelegationController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DeviceSettingsController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\DeviceIngestionController;
use App\Http\Controllers\EmailSettingsController;
use App\Http\Controllers\AutoCheckoutSettingsController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeImportController;
use App\Http\Controllers\LeaveBalanceController;
use App\Http\Controllers\LeaveEncashmentController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\LeaverChecklistController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OvertimeApprovalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\PunchCorrectionRequestController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RoleRightsController;
use App\Http\Controllers\RoleTemplateController;
use App\Http\Controllers\SecurityRosterController;
use App\Http\Controllers\ShiftChangeRequestController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth'])->name('dashboard');

// ADMS push (ZKTeco K40 Pro, 2026-12-06) - PUBLIC routes, outside
// the auth group: a fingerprint terminal cannot log in, so these
// endpoints authenticate the DEVICE instead (serial allowlist +
// optional IP/comm-key checks in AdmsPushController). They are also
// CSRF-exempt in bootstrap/app.php (iclock/*) - a device cannot
// send a CSRF token. Throttled: a device polls getrequest every few
// seconds, so 120 requests/minute per IP is plenty and stops a
// runaway device from hammering the server.
Route::get('/iclock/getrequest', [AdmsPushController::class, 'getrequest'])->middleware('throttle:120,1')->name('adms.getrequest');
Route::get('/iclock/cdata', [AdmsPushController::class, 'cdataGet'])->middleware('throttle:120,1')->name('adms.cdata.get');
Route::post('/iclock/cdata', [AdmsPushController::class, 'cdata'])->middleware('throttle:120,1')->name('adms.cdata');

Route::middleware(['auth', 'throttle:authenticated-writes'])->group(function () {
    // My Record (Haroon, 2026-12-04 - URGENT fix): a DEDICATED route
    // for the logged-in user's own record. The nav used to link
    // straight to employees.show with users.employee_id - so for ANY
    // login whose account is not linked (employee_id null) the link
    // simply VANISHED (desktop + mobile), and for a linked employee
    // whose record was deleted it 404'd with no explanation. This
    // route resolves the link itself: linked → own record; not
    // linked / record gone → dashboard with a clear message saying
    // to ask an admin to link the account. Must stay BEFORE the
    // employees resource below (same first segment family).
    Route::get('my-record', [EmployeeController::class, 'myRecord'])->name('my-record');
    // CSV import / export (Haroon, 2026-12-06): must stay BEFORE the
    // employees resource - 'employees/import' would otherwise match
    // employees.show with {employee} = 'import'.
    Route::get('employees/import', [EmployeeImportController::class, 'create'])->name('employees.import');
    Route::get('employees/import/template', [EmployeeImportController::class, 'template'])->name('employees.import.template');
    Route::post('employees/import/preview', [EmployeeImportController::class, 'preview'])->name('employees.import.preview');
    Route::post('employees/import/confirm', [EmployeeImportController::class, 'confirm'])->name('employees.import.confirm');
    // Bulk photo upload (Haroon, 2026-12-07): photo ka naam employee
    // ID hota hai (7044.jpg), match ho to attach, warna staged.
    Route::post('employees/import/photos', [EmployeeImportController::class, 'photos'])->name('employees.import.photos');
    Route::get('employees/export', [EmployeeImportController::class, 'export'])->name('employees.export');
    Route::resource('employees', EmployeeController::class);
    // Leaver checklist tick (Haroon, 2026-12-06 - E2): device
    // template manual item - Admin/HR machine par delete kar ke tick.
    Route::patch('employees/{employee}/leaver-checklist', [LeaverChecklistController::class, 'update'])->name('employees.leaver-checklist.update');
    // Login / user management (admin only): create a login, link it to
    // an employee, set its role, reset its password.
    Route::resource('users', UserController::class)->except(['show']);
    // Per-user rights checklist (Haroon, 2026-12-06): super_admin
    // only (gate `manage-user-permissions` in the controller).
    Route::post('users/{user}/permissions', [UserController::class, 'updatePermissions'])->name('users.permissions.update');
    // Password reset (Haroon, 2026-12-06): a dedicated form so an
    // IT user with the grant can reset a password too - IT cannot
    // open the Users list or the edit page (admin-only). The gate
    // `reset-user-passwords` (with the target) decides who may use
    // it; the Users list button only links here when it passes.
    Route::get('users/{user}/reset-password', [UserController::class, 'resetPasswordForm'])->name('users.reset-password');
    Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password.update');
    // Acting Head delegations (Haroon, 2026-12-06, Phase 3):
    // super_admin only (gate `manage-delegations` in the
    // controller). Grant on the user edit page; revoke from there
    // or from the Role Rights page list.
    Route::post('users/{user}/delegations', [DelegationController::class, 'store'])->name('users.delegations.store');
    Route::post('delegations/{delegation}/revoke', [DelegationController::class, 'revoke'])->name('delegations.revoke');
    // Role templates (Haroon, 2026-12-06, Phase 3): super_admin
    // only (gate `manage-role-templates`). Apply from the user
    // edit page; manage from the Role Rights page.
    Route::post('users/{user}/apply-template', [RoleTemplateController::class, 'apply'])->name('users.apply-template');
    // Maker-checker queue (Haroon, 2026-12-06, Phase 3): admin /
    // super_admin only (gate `view-approvals` in the controller).
    Route::get('approvals', [ApprovalRequestController::class, 'index'])->name('approvals.index');
    Route::post('approvals/{approval}/approve', [ApprovalRequestController::class, 'approve'])->name('approvals.approve');
    Route::post('approvals/{approval}/reject', [ApprovalRequestController::class, 'reject'])->name('approvals.reject');
    // Department Directory (Haroon, 2026-12-06): read-only accordion
    // of photo cards - own route, own gate (view-department-cards).
    Route::get('department-directory', [DepartmentController::class, 'directory'])->name('departments.directory');
    Route::resource('departments', DepartmentController::class);
    Route::resource('shifts', ShiftController::class);
    Route::resource('devices', DeviceController::class);
    // Device Settings (2026-12-04): global offline-alert defaults -
    // threshold + alerts on/off + HR recipients. Admin/IT only (gate
    // manage-devices, same as the Devices pages). Per-device overrides
    // live on the device edit form.
    Route::get('device-settings', [DeviceSettingsController::class, 'index'])->name('device-settings.index');
    Route::post('device-settings', [DeviceSettingsController::class, 'update'])->name('device-settings.update');
    // Device connection test: config check only (no ping/TCP probe - the
    // app server cannot reach the campus LAN), records the admin's
    // on-site result. Never claims the device is online.
    Route::post('devices/{device}/test-connection', [DeviceController::class, 'testConnection'])->name('devices.test-connection');
    // ADMS/SDK ingestion STUB: status page + request action only; the
    // job logs "ingestion not yet live" and writes nothing.
    Route::get('devices/{device}/ingestion-status', [DeviceIngestionController::class, 'status'])->name('devices.ingestion-status');
    Route::post('devices/{device}/ingest', [DeviceIngestionController::class, 'ingest'])->name('devices.ingest');
    Route::resource('punches', AttendancePunchController::class)->only(['index', 'store']);
    // Punch correction requests (Round 5 P1 #17): missed-punch flow -
    // employee requests, admin approves (punches are created) or rejects.
    Route::resource('punch-corrections', PunchCorrectionRequestController::class)->only(['index', 'create', 'store']);
    Route::post('punch-corrections/{punchCorrection}/approve', [PunchCorrectionRequestController::class, 'approve'])->name('punch-corrections.approve');
    Route::post('punch-corrections/{punchCorrection}/reject', [PunchCorrectionRequestController::class, 'reject'])->name('punch-corrections.reject');
    // D21: Withdraw - the owner takes back their own pending request.
    Route::delete('punch-corrections/{punchCorrection}', [PunchCorrectionRequestController::class, 'destroy'])->name('punch-corrections.destroy');
    // Shift change requests (Haroon, 2026-12-04): employee asks to
    // move to another shift from a date. Two-step approval - the
    // Department Head approves first (status 'head_approved'), then
    // HR/Admin gives the FINAL approval (status 'approved') and only
    // that step changes the employee's shift. No edit route: a
    // request cannot be rewritten after filing (same as corrections).
    Route::resource('shift-changes', ShiftChangeRequestController::class)->only(['index', 'create', 'store']);
    Route::post('shift-changes/{shiftChange}/approve', [ShiftChangeRequestController::class, 'approve'])->name('shift-changes.approve');
    Route::post('shift-changes/{shiftChange}/reject', [ShiftChangeRequestController::class, 'reject'])->name('shift-changes.reject');
    // D21: Withdraw - the owner takes back their own pending request.
    Route::delete('shift-changes/{shiftChange}', [ShiftChangeRequestController::class, 'destroy'])->name('shift-changes.destroy');
    // Security roster (Haroon, 2026-12-06): guard-admin dashboard -
    // Security Head sab guards ki duty lagata hai, regular guard
    // sirf apni row dekhta hai. Gates AppServiceProvider mein;
    // controller authorize + scope karta hai. Preferences POST
    // section toggles save karta hai (users.roster_preferences).
    Route::get('security-roster', [SecurityRosterController::class, 'index'])->name('security-roster.index');
    Route::patch('security-roster/{employee}', [SecurityRosterController::class, 'updateAssignment'])->name('security-roster.update');
    Route::post('security-roster/preferences', [SecurityRosterController::class, 'updatePreferences'])->name('security-roster.preferences');
    Route::resource('leaves', LeaveController::class)->parameters(['leaves' => 'leave']);
    // Leave decisions are separate actions (not a silent Edit flip):
    // approve sets status + decided_by/decided_at, reject requires a note.
    Route::post('leaves/{leave}/approve', [LeaveController::class, 'approve'])->name('leaves.approve');
    Route::post('leaves/{leave}/reject', [LeaveController::class, 'reject'])->name('leaves.reject');
    // Two-step approval (2026-12-04, P0-1): final approval, HR/admin
    // ONLY - moves head_approved -> approved and consumes the balance.
    // A department manager gets a 403 here even for their own
    // department (Gate 'final-approve-leaves').
    Route::post('leaves/{leave}/final-approve', [LeaveController::class, 'finalApprove'])->name('leaves.final-approve');
    // Cancel a leave (Round 4 P0 #3): pending - owner or approver; approved - approver only, never the owner, mandatory note; rejected/cancelled are final.
    Route::post('leaves/{leave}/cancel', [LeaveController::class, 'cancel'])->name('leaves.cancel');
    // Holiday calendar (HR Fix, Team A): admin/HR CRUD (date + name).
    // Holidays are excluded from working-day counts (leaves, report,
    // dashboard). No show route - index lists everything.
    Route::resource('holidays', HolidayController::class)->except(['show']);
    // Leave entitlements (HR/admin): adjust entitled days per employee/type/year.
    Route::get('leave-balances', [LeaveBalanceController::class, 'index'])->name('leave-balances.index');
    // Create a missing balance row (POST only - the index GET never writes).
    Route::post('leave-balances', [LeaveBalanceController::class, 'store'])->name('leave-balances.store');
    Route::patch('leave-balances/{leaveBalance}', [LeaveBalanceController::class, 'update'])->name('leave-balances.update');
    // Year-end leave encashment (Haroon, 2026-12-04): OPTIONAL, OFF by
    // default. Report is calculated live, never pays automatically;
    // settings + Mark Paid/Unpaid are Admin/HR only (gates in
    // AppServiceProvider); the controller scopes everyone else to
    // their own department / own row, read-only.
    Route::get('year-end-encashment', [LeaveEncashmentController::class, 'index'])->name('year-end-encashment.index');
    Route::get('year-end-encashment/settings', [LeaveEncashmentController::class, 'settings'])->name('year-end-encashment.settings');
    Route::post('year-end-encashment/settings', [LeaveEncashmentController::class, 'updateSettings'])->name('year-end-encashment.settings.update');
    Route::post('year-end-encashment/mark-paid', [LeaveEncashmentController::class, 'markPaid'])->name('year-end-encashment.mark-paid');
    Route::post('year-end-encashment/mark-unpaid', [LeaveEncashmentController::class, 'markUnpaid'])->name('year-end-encashment.mark-unpaid');
    // Monthly attendance report (payroll) + CSV export.
    Route::get('reports/monthly', [ReportController::class, 'monthly'])->name('reports.monthly');
    Route::get('reports/monthly.csv', [ReportController::class, 'exportCsv'])->name('reports.monthly.csv');
    // Payroll Export (Haroon, 2026-12-04): same monthly CSV under the
    // payroll name - the monthly report IS the payroll export
    // (days/hours only, no salary). One-click download from the
    // report page.
    Route::get('reports/payroll.csv', [ReportController::class, 'exportCsv'])->name('reports.payroll.csv');
    // Overtime approvals (payroll): Admin/HR record OT entries and
    // approve/reject them. Only APPROVED OT hours count in payroll.
    Route::get('overtime-approvals', [OvertimeApprovalController::class, 'index'])->name('overtime-approvals.index');
    Route::post('overtime-approvals', [OvertimeApprovalController::class, 'store'])->name('overtime-approvals.store');
    Route::post('overtime-approvals/{overtimeApproval}/approve', [OvertimeApprovalController::class, 'approve'])->name('overtime-approvals.approve');
    Route::post('overtime-approvals/{overtimeApproval}/reject', [OvertimeApprovalController::class, 'reject'])->name('overtime-approvals.reject');
    // Daily attendance detail (Role Test HR): one date, every employee
    // named present/late/on leave/absent - not just counts.
    Route::get('reports/daily', [ReportController::class, 'daily'])->name('reports.daily');
    // In-app notifications (Panel P1): database notifications only, no email.
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    // Email Settings (Haroon, 2026-12-04): the email OPTION exists
    // now, live sending comes later. Admin-only page: honest OFF
    // status, planned SMTP settings (no password field anywhere), and
    // a test button that refuses while sending is off - never fakes
    // a sent email. In-app notifications are untouched.
    Route::get('email-settings', [EmailSettingsController::class, 'index'])->name('email-settings.index');
    Route::post('email-settings', [EmailSettingsController::class, 'update'])->name('email-settings.update');
    Route::post('email-settings/test', [EmailSettingsController::class, 'test'])->name('email-settings.test');
    // Role Rights (Haroon, 2026-12-06): role-level permission
    // toggles - super_admin only (gate `manage-role-rights`).
    // ?role= picks the role (department_manager / hr / it /
    // employee); admin / super_admin rights are never toggleable.
    Route::get('role-rights', [RoleRightsController::class, 'index'])->name('role-rights.index');
    Route::put('role-rights', [RoleRightsController::class, 'update'])->name('role-rights.update');
    // Role templates (Haroon, 2026-12-06, Phase 3): managed on
    // the Role Rights page - super_admin only (gate
    // `manage-role-templates` in the controller).
    Route::get('role-rights/templates/create', [RoleTemplateController::class, 'create'])->name('role-templates.create');
    Route::post('role-rights/templates', [RoleTemplateController::class, 'store'])->name('role-templates.store');
    Route::get('role-rights/templates/{template}/edit', [RoleTemplateController::class, 'edit'])->name('role-templates.edit');
    Route::put('role-rights/templates/{template}', [RoleTemplateController::class, 'update'])->name('role-templates.update');
    Route::delete('role-rights/templates/{template}', [RoleTemplateController::class, 'destroy'])->name('role-templates.destroy');

    // Auto Check-Out Settings (Haroon, 2026-12-04): the global
    // switch for auto check-out. DEFAULT IS OFF - the command does
    // nothing until an Admin turns it ON here, and each shift must
    // also opt in on its own edit page. Admin-only (gate
    // `manage-auto-checkout` in AppServiceProvider).
    Route::get('auto-checkout-settings', [AutoCheckoutSettingsController::class, 'index'])->name('auto-checkout-settings.index');
    Route::post('auto-checkout-settings', [AutoCheckoutSettingsController::class, 'update'])->name('auto-checkout-settings.update');
    // Backups (IT + admin only, read-only list + download; no delete).
    Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
    // Run backup:database now from the UI (same command as the 02:00 schedule).
    Route::post('backups/run', [BackupController::class, 'run'])->name('backups.run');
    // Restore from the UI (Role Test Admin/IT): maker-checker
    // (Haroon, 2026-12-06, Phase 3) - this route only FILES the
    // restore request; a second admin approves it in the queue
    // and the restore runs then (ApprovalExecutor). The command
    // itself takes a pre-restore safety copy.
    // Round 3 (Team 4 P1 - step-up auth): a restore rewrites the whole
    // database, so it requires a fresh password confirmation first
    // (password.confirm middleware - the confirm-password screen
    // already exists in routes/auth.php).
    // Flow fix (2026-12-08): the confirmation MUST sit on a GET
    // page (backups.restore.confirm below), NOT on this POST route
    // alone. ConfirmablePasswordController::store() does
    // redirect()->intended(), which GET-redirects - so confirming
    // from a POST URL sent the user back with GET to a POST-only
    // route (405), and restore needed a second click. The GET page
    // is the intended URL now, so one confirm lands straight on
    // it and its form POSTs here. The middleware stays on this
    // POST too, so a direct POST still needs a fresh confirmation.
    Route::get('backups/{file}/restore', [BackupController::class, 'confirmRestore'])->middleware('password.confirm')->name('backups.restore.confirm');
    Route::post('backups/{file}/restore', [BackupController::class, 'restore'])->middleware('password.confirm')->name('backups.restore');
    Route::get('backups/{file}/download', [BackupController::class, 'download'])->name('backups.download');
    // Append-only audit log viewer (no create/update/delete routes).
    // Audit Trail report (Haroon, 2026-12-04): CSV export of the same
    // filtered list - same gate (admin / HR / IT only).
    Route::get('audit-logs.csv', [AuditLogController::class, 'exportCsv'])->name('audit-logs.csv');
    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    // Profile photo (Haroon, 2026-12-04): own picture only - the
    // route has no {user} id, so nobody can change anyone else's
    // photo from here. JPG/PNG/WebP, max 2 MB. Plain picture only,
    // never a fingerprint/biometric image.
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo.update');
    Route::delete('/profile/photo', [ProfileController::class, 'removePhoto'])->name('profile.photo.remove');
    // Two-factor authentication (Haroon, 2026-12-06 - A1, TOTP):
    // enrolment Profile se, challenge login ke baad.
    // M-3 (2026-12-07): challenge aur confirm par throttle -
    // bina is ke chori hua password + 6-digit code ki unlimited
    // guessing chalti (TOTP ±1 window mein har 30 second mein
    // 3 valid codes). Challenge 5/minute, confirm 10/minute.
    // Security audit Q4 (2026-12-09): challenge ab named limiter
    // hai, user email + IP key, IP-only nahi (campus NAT).
    Route::get('/profile/two-factor', [TwoFactorController::class, 'showSetup'])->name('profile.two-factor.show');
    Route::post('/profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('profile.two-factor.confirm');
    Route::get('/profile/two-factor/recovery-codes', [TwoFactorController::class, 'showRecoveryCodes'])->name('profile.two-factor.recovery-codes');
    Route::post('/profile/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateCodes'])->name('profile.two-factor.recovery-codes.regenerate');
    Route::post('/profile/two-factor/disable', [TwoFactorController::class, 'disable'])->name('profile.two-factor.disable');
    Route::get('/two-factor-challenge', [TwoFactorController::class, 'showChallenge'])->name('two-factor-challenge.show');
    Route::post('/two-factor-challenge', [TwoFactorController::class, 'challenge'])->middleware('throttle:two-factor-challenge')->name('two-factor-challenge.verify');
    // Profile photo view (Haroon, 2026-12-06 - G2): photo ab public
    // /storage URL se nahi, is authenticated route se milti hai.
    // {path} mein slash hai ('profile-photos/xxx.jpg'), is liye
    // where('.*') - bina iske route match hi nahi hota.
    Route::get('/profile-photos/{path}', [ProfilePhotoController::class, 'show'])
        ->where('path', '.*')
        ->name('profile-photos.show');
});

require __DIR__.'/auth.php';
