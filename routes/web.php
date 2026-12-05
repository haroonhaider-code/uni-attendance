<?php

// Yeh file app ke saare web routes rakhti hai — kaunsa URL kis controller/action ko kholta hai.
// Home page '/' sab ke liye khula hai; baaki saare routes sirf login ke baad khulte hain (auth middleware).
// Role ki checking (kaun Admin/HR/Head/Employee hai) route level par nahi hoti — gates aur
// controllers mein hoti hai; har group ke neeche likha hai ke kaun use kar sakta hai aur kyun.
use App\Http\Controllers\AttendancePunchController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DeviceSettingsController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\DeviceIngestionController;
use App\Http\Controllers\EmailSettingsController;
use App\Http\Controllers\AutoCheckoutSettingsController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\LeaveBalanceController;
use App\Http\Controllers\LeaveEncashmentController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OvertimeApprovalController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PunchCorrectionRequestController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ShiftChangeRequestController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});
// Dashboard: sirf login user khol sakta hai (auth middleware) —
// bina login ke login page par bhej diya jata hai.
Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth'])->name('dashboard');

// Neeche ka poora group sirf login users ke liye hai (auth middleware) —
// bina login koi route nahi khulta, kyunke attendance data sensitive hai
// aur har action ka pata hona chahiye ke kis user ne kiya.
Route::middleware('auth')->group(function () {
    // My Record (Haroon, 2026-12-04 — URGENT fix): login user ki APNI record ke liye khaas route.
    // Sirf login user khol sakta hai (auth group ke andar hai).
    // Pehle nav seedha employees.show par jata tha — jis login ka account link nahi tha
    // (employee_id null), us ka link ghayab ho jata tha (desktop + mobile),
    // aur jis ki record delete ho chuki thi, us ko bina wajah 404 milta tha.
    // Yeh route khud faisla karta hai: linked ho to apni record dikhao;
    // link na ho ya record na mile to dashboard par saaf message ke saath
    // ke admin se account link karwayein.
    // Neeche wale employees resource se PEHLE rehna chahiye
    // (pehla hissa same hai — warna my-record employees.show samajh liya jata).
    Route::get('my-record', [EmployeeController::class, 'myRecord'])->name('my-record');
    // Employees: poora CRUD (list, banao, dekho, badlo, hatao). Is route par koi role middleware
    // nahi hai — role ki checking controller/gate mein hoti hai; aam employee sirf apni record
    // dekh sakta hai, badal nahi sakta.
    // TODO: confirm karna hai — employees ke har action par kaunsa gate/policy lagta hai.
    Route::resource('employees', EmployeeController::class);
    // Login / user management (sirf admin): naya login banao, employee se link karo, role set karo, password reset karo.
    // Kyun: login aur role dena sab se sensitive kaam hai — galat haath mein gaya to koi bhi admin ban sakta hai.
    Route::resource('users', UserController::class)->except(['show']);
    // Departments: poora CRUD. Is route par koi role middleware nahi hai — role ki checking controller/gate mein hoti hai.
    // TODO: confirm karna hai — departments kaun manage kar sakta hai (admin/HR?).
    Route::resource('departments', DepartmentController::class);
    // Shifts: poora CRUD. Is route par koi role middleware nahi hai — role ki checking controller/gate mein hoti hai.
    // TODO: confirm karna hai — shifts kaun manage kar sakta hai.
    Route::resource('shifts', ShiftController::class);
    // Devices (biometric machines): poora CRUD. Is route par koi role middleware nahi hai — role ki checking controller/gate mein hoti hai.
    // TODO: confirm karna hai — devices kaun manage kar sakta hai (admin/IT?).
    Route::resource('devices', DeviceController::class);
    // Device Settings (2026-12-04): offline-alert ki global default setting — threshold, alerts on/off,
    // aur HR ko kis ko alert jaye. Sirf Admin/IT (gate manage-devices, devices pages wala hi gate).
    // Kyun: galat threshold se ya to har waqt ghalat alert aayenge ya asal offline device chhup jayega.
    // Har device ki apni setting us ke edit form par hoti hai.
    Route::get('device-settings', [DeviceSettingsController::class, 'index'])->name('device-settings.index');
    Route::post('device-settings', [DeviceSettingsController::class, 'update'])->name('device-settings.update');
    // Device connection test: sirf setting check karta hai (koi ping/TCP probe nahi — app server
    // campus LAN tak nahi pahunch sakta), aur admin ka on-site result record karta hai.
    // Kabhi daawa nahi karta ke device online hai.
    Route::post('devices/{device}/test-connection', [DeviceController::class, 'testConnection'])->name('devices.test-connection');
    // STUB: ADMS/SDK ingestion abhi live nahi hai — sirf status page aur request action hai;
    // job sirf "ingestion not yet live" log karta hai aur kuch likhta nahi.
    Route::get('devices/{device}/ingestion-status', [DeviceIngestionController::class, 'status'])->name('devices.ingestion-status');
    Route::post('devices/{device}/ingest', [DeviceIngestionController::class, 'ingest'])->name('devices.ingest');
    // Punches (hazri): sirf list aur naya punch — edit/delete route nahi hai, kyunke hazri ka
    // record badalna galat use ka rasta kholta hai; ghalti ho to correction request se theek hoti hai.
    Route::resource('punches', AttendancePunchController::class)->only(['index', 'store']);
    // Punch correction requests: chhooti hui punch ki darkhwast — employee darkhwast deta hai,
    // admin approve kare to punch banta hai, warna reject.
    Route::resource('punch-corrections', PunchCorrectionRequestController::class)->only(['index', 'create', 'store']);
    Route::post('punch-corrections/{punchCorrection}/approve', [PunchCorrectionRequestController::class, 'approve'])->name('punch-corrections.approve');
    Route::post('punch-corrections/{punchCorrection}/reject', [PunchCorrectionRequestController::class, 'reject'])->name('punch-corrections.reject');
    // Shift change requests (Haroon, 2026-12-04): employee kisi date se
    // doosri shift par jaane ki darkhwast deta hai.
    // Do-step approval — pehle Department Head approve karta hai
    // (status 'head_approved'), phir HR/Admin FINAL approval deta hai (status 'approved') aur
    // sirf usi step par employee ki shift badalti hai. Edit route nahi hai:
    // darkhwast file karne ke baad dobara likhi nahi ja sakti (corrections jaisa hi rule).
    Route::resource('shift-changes', ShiftChangeRequestController::class)->only(['index', 'create', 'store']);
    Route::post('shift-changes/{shiftChange}/approve', [ShiftChangeRequestController::class, 'approve'])->name('shift-changes.approve');
    Route::post('shift-changes/{shiftChange}/reject', [ShiftChangeRequestController::class, 'reject'])->name('shift-changes.reject');
    // Leaves: poora CRUD.
    Route::resource('leaves', LeaveController::class);
    // Leave ke faisle alag actions hain (khamoshi se Edit flip nahi): approve status + decided_by/decided_at
    // set karta hai, reject ke liye note lazmi hai — taake har faisle ka record aur wajah maujood ho.
    Route::post('leaves/{leave}/approve', [LeaveController::class, 'approve'])->name('leaves.approve');
    Route::post('leaves/{leave}/reject', [LeaveController::class, 'reject'])->name('leaves.reject');
    // Two-step approval (2026-12-04): final approval, SIRF HR/admin —
    // head_approved -> approved karta hai aur balance kharch karta hai.
    // Apne department ka Department Head bhi yahan 403 payega
    // (Gate 'final-approve-leaves') — kyunke aakhri faisla HR ka hai, taake balance ghalat na kate.
    Route::post('leaves/{leave}/final-approve', [LeaveController::class, 'finalApprove'])->name('leaves.final-approve');
    // Leave cancel: pending ho to owner ya approver; approved ho to sirf approver, owner kabhi nahi, aur note lazmi hai; rejected/cancelled aakhri hain.
    Route::post('leaves/{leave}/cancel', [LeaveController::class, 'cancel'])->name('leaves.cancel');
    // Holiday calendar: admin/HR CRUD (date + naam). Chhuttiyan working-day ki ginti se bahar hoti hain
    // (leaves, report, dashboard) — taake chhutti wale din hazri/short na gine jayein.
    // Show route nahi hai — index mein sab kuch list hota hai.
    Route::resource('holidays', HolidayController::class)->except(['show']);
    // Leave entitlements (HR/admin): har employee/type/saal ke entitled din badlo.
    Route::get('leave-balances', [LeaveBalanceController::class, 'index'])->name('leave-balances.index');
    // Balance row banao jo missing hai (sirf POST — GET index kabhi kuch likhta nahi).
    Route::post('leave-balances', [LeaveBalanceController::class, 'store'])->name('leave-balances.store');
    Route::patch('leave-balances/{leaveBalance}', [LeaveBalanceController::class, 'update'])->name('leave-balances.update');
    // Year-end leave encashment (Haroon, 2026-12-04): OPTIONAL, default OFF.
    // Report live calculate hoti hai, kabhi khud-ba-khud payment nahi hoti;
    // settings + Mark Paid/Unpaid sirf Admin/HR (gates AppServiceProvider mein hain);
    // controller baaki sab ko sirf apne department / apni row tak mehdood rakhta hai,
    // read-only — koi apni marzi se payment mark nahi kar sakta.
    Route::get('year-end-encashment', [LeaveEncashmentController::class, 'index'])->name('year-end-encashment.index');
    Route::get('year-end-encashment/settings', [LeaveEncashmentController::class, 'settings'])->name('year-end-encashment.settings');
    Route::post('year-end-encashment/settings', [LeaveEncashmentController::class, 'updateSettings'])->name('year-end-encashment.settings.update');
    Route::post('year-end-encashment/mark-paid', [LeaveEncashmentController::class, 'markPaid'])->name('year-end-encashment.mark-paid');
    Route::post('year-end-encashment/mark-unpaid', [LeaveEncashmentController::class, 'markUnpaid'])->name('year-end-encashment.mark-unpaid');
    // Monthly attendance report (payroll) + CSV export. TODO: confirm karna hai — monthly report aur CSV kaun khol sakta hai (controller/gate check karna hai).
    Route::get('reports/monthly', [ReportController::class, 'monthly'])->name('reports.monthly');
    Route::get('reports/monthly.csv', [ReportController::class, 'exportCsv'])->name('reports.monthly.csv');
    // Payroll Export (Haroon, 2026-12-04): monthly CSV hi payroll export ke naam se hai —
    // monthly report HI payroll export hai (sirf din/ghante, koi salary nahi).
    // Report page se one-click download.
    // TODO: confirm karna hai — payroll CSV kaun download kar sakta hai.
    Route::get('reports/payroll.csv', [ReportController::class, 'exportCsv'])->name('reports.payroll.csv');
    // Overtime approvals (payroll): Admin/HR OT entries record karte hain aur approve/reject karte hain.
    // Payroll mein sirf APPROVED OT ghante gine jate hain.
    Route::get('overtime-approvals', [OvertimeApprovalController::class, 'index'])->name('overtime-approvals.index');
    Route::post('overtime-approvals', [OvertimeApprovalController::class, 'store'])->name('overtime-approvals.store');
    Route::post('overtime-approvals/{overtimeApproval}/approve', [OvertimeApprovalController::class, 'approve'])->name('overtime-approvals.approve');
    Route::post('overtime-approvals/{overtimeApproval}/reject', [OvertimeApprovalController::class, 'reject'])->name('overtime-approvals.reject');
    // Daily attendance detail: ek date par har employee ka naam — present/late/on leave/absent, sirf ginti nahi.
    // TODO: confirm karna hai — daily report kaun khol sakta hai (controller/gate check karna hai).
    Route::get('reports/daily', [ReportController::class, 'daily'])->name('reports.daily');
    // In-app notifications: sirf database wali notifications, koi email nahi. TODO: confirm karna hai — notifications kis ki dikhti hain (sirf apni ya sab ki).
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::post('notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    // Email Settings (Haroon, 2026-12-04): email ka OPTION ab hai, live sending baad mein aayegi.
    // Sirf Admin ka page: imandari se OFF status, planned SMTP settings (password ka field kahin nahi),
    // aur test button sending OFF hote hue mana kar deta hai — kabhi jhoota "sent" nahi dikhata.
    // In-app notifications ko is se koi farq nahi parta.
    // Kyun admin-only: email setting badal gayi to alerts ghalat jagah ja sakte hain ya band ho sakte hain.
    Route::get('email-settings', [EmailSettingsController::class, 'index'])->name('email-settings.index');
    Route::post('email-settings', [EmailSettingsController::class, 'update'])->name('email-settings.update');
    Route::post('email-settings/test', [EmailSettingsController::class, 'test'])->name('email-settings.test');

    // Auto Check-Out Settings (Haroon, 2026-12-04): auto check-out ka global switch.
    // DEFAULT OFF hai — command kuch nahi karta jab tak Admin yahan ON na kare,
    // aur har shift ko bhi apne edit page par alag se opt-in karna hota hai.
    // Sirf Admin (gate `manage-auto-checkout`, AppServiceProvider mein).
    // Do layers hain — global switch aur shift opt-in — taake aik ghalti se sab ki hazri na badle.
    // Kyun: bina permission ke check-out lag gaya to hazri ka record ghalat ban jayega.
    Route::get('auto-checkout-settings', [AutoCheckoutSettingsController::class, 'index'])->name('auto-checkout-settings.index');
    Route::post('auto-checkout-settings', [AutoCheckoutSettingsController::class, 'update'])->name('auto-checkout-settings.update');
    // Backups (sirf IT + admin, read-only list + download; delete nahi hai).
    Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
    // Abhi backup chalao: UI se backup:database command chalti hai (wahi jo 02:00 schedule par chalti hai).
    Route::post('backups/run', [BackupController::class, 'run'])->name('backups.run');
    // UI se restore (Admin/IT): chuni hui file par backup:restore --force chalata hai,
    // view mein confirmation dialog ke saath,
    // aur command khud pehle safety copy bana leta hai.
    // Step-up auth: restore poora database dobara likhta hai,
    // is liye pehle taaza password confirmation lazmi hai
    // (password.confirm middleware — confirm-password screen
    // routes/auth.php mein pehle se hai).
    Route::post('backups/{file}/restore', [BackupController::class, 'restore'])->middleware('password.confirm')->name('backups.restore');
    Route::get('backups/{file}/download', [BackupController::class, 'download'])->name('backups.download');
    // Audit log viewer — sirf dekhne ke liye hai (create/update/delete routes nahi hain).
    // Kyun: audit log badla na ja sake — is liye sirf read routes hain.
    // Audit Trail report (Haroon, 2026-12-04): usi filtered list ka CSV export — wahi gate (sirf admin / HR / IT).
    Route::get('audit-logs.csv', [AuditLogController::class, 'exportCsv'])->name('audit-logs.csv');
    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    // Profile photo (Haroon, 2026-12-04): sirf apni picture — route mein koi {user} id nahi hai,
    // is liye yahan se koi kisi aur ki photo nahi badal sakta. JPG/PNG/WebP, max 2 MB.
    // Kyun: photo badalna sirf apne account tak mehdood rahe — koi doosre ki pehchan na badal sake.
    // Sirf aam picture, kabhi fingerprint/biometric image nahi.
    Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo.update');
    Route::delete('/profile/photo', [ProfileController::class, 'removePhoto'])->name('profile.photo.remove');
});

require __DIR__.'/auth.php';
