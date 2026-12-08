<?php

namespace App\Models;

use App\Services\ApprovalExecutor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Maker-checker (Haroon, 2026-12-06, Phase 3): a sensitive action
 * is REQUESTED by one admin and only APPLIES when a second admin
 * (admin/super_admin, never the requester) approves it.
 *
 * Covered actions (see ApprovalExecutor for the exact hooks):
 *   employee.delete   - delete an employee record
 *   backup.restore    - restore the database from a backup file
 *   overtime.approve  - approve an overtime entry (payroll-affecting)
 *
 * NOT covered: encashment mark-paid/mark-unpaid and encashment
 * settings - their execution paths are long controller methods
 * (row-lock transactions + calculator guards) with no clean
 * extraction point; payroll export is read-only, so there is
 * nothing to approve. Those stay single-step for now.
 */
class ApprovalRequest extends Model
{
    public const ACTIONS = [
        'employee.delete' => 'Delete employee',
        'backup.restore' => 'Restore backup',
        'overtime.approve' => 'Approve overtime',
    ];

    // M-11 (2026-12-07): status / approver_id / decided_at /
    // requester_id yahan NAHI hain - yeh sirf approveBy() /
    // rejectBy() / request() ke andar explicit assignment se
    // likhe jate hain. Mass-assignment se koi requester apni
    // request ko khud 'approved' na bana sake, ya approver /
    // decided_at na badal sake.
    protected $fillable = [
        'action',
        'target_type',
        'target_id',
        'description',
        'payload',
        'decision_note',
    ];

    // M-6 (2026-12-07): approveBy() ke baad yahan pata chalta
    // hai ke action waqai apply hua ya sirf queue hua -
    // 'applied' (sync run ho gaya) ya 'queued' (queue worker
    // ka intezar hai, abhi apply nahi hua). Controller isi se
    // flash message chunta hai, taake "Approved and applied"
    // us waqt na likha jaye jab restore sirf queue hua ho.
    // Yeh DB column NAHI hai - sirf is request ki memory.
    public ?string $executionOutcome = null;

    protected $casts = [
        'payload' => 'array',
        'decided_at' => 'datetime',
    ];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function label(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }

    // actionLabel() sirf approvals index view ke liye hai - view
    // $request->actionLabel() pukarta hai. Yeh label() ka alias
    // hai, koi naya label NAHI banata - action ka naam hamesha
    // label() (ACTIONS map) se aata hai, taake do jagah alag
    // naam na ban jayein.
    public function actionLabel(): string
    {
        return $this->label();
    }

    /** Pending requests, oldest first (the queue is worked in order). */
    public static function pendingList()
    {
        return static::query()
            ->with(['requester.employee', 'approver'])
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->get();
    }

    public static function pendingCount(): int
    {
        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable('approval_requests')) {
                return 0;
            }

            return (int) static::query()->where('status', 'pending')->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * File a request. The action does NOT apply here - only the
     * row is created, and the request is audited. Execution happens
     * in approveBy(), by a second admin.
     *
     * L-12 (2026-12-07): usi action + target ki pending request
     * pehle se ho to nayi row NAHI banti - wahi pending request
     * wapas milti hai. Do pending requests ka matlab hota do
     * approvals, aur doosri approval pehli ko execute kar chuki
     * hoti (double restore / double delete ka rasta). Backup
     * restore ka target nahi hota (null), is liye wahan payload
     * ki file bhi match honi chahiye - doosri file ki restore
     * alag request hai.
     */
    public static function request(string $action, User $requester, string $description, array $payload = [], ?string $targetType = null, ?int $targetId = null): self
    {
        $existing = static::query()
            ->where('action', $action)
            ->where('status', 'pending')
            ->get()
            ->first(function (self $row) use ($targetType, $targetId, $payload) {
                if ($row->target_type !== $targetType || (int) $row->target_id !== (int) $targetId) {
                    return false;
                }
                // Target na ho (backup restore) to payload se
                // farq karo - doosri file ki restore alag hai.
                if ($targetType === null && $targetId === null) {
                    return ($row->payload ?? []) == $payload;
                }

                return true;
            });

        if ($existing !== null) {
            return $existing;
        }

        // M-11: requester_id / status fillable NAHI hain - yahan
        // explicit assignment se likhte hain, taake mass-assignment
        // se koi inhe kabhi set na kar sake.
        $request = new static([
            'action' => $action,
            'description' => $description,
            'payload' => $payload,
            'target_type' => $targetType,
            'target_id' => $targetId,
        ]);
        $request->requester_id = $requester->id;
        $request->status = 'pending';
        $request->save();

        AuditLog::record('approval.requested', $request, null, [
            'action' => $action,
            'description' => $description,
            'requested_by' => $requester->email,
        ]);

        return $request;
    }

    /**
     * Approve + execute. Returns null on success, or an error
     * message when the execution refused (the request stays pending
     * then, so it can be retried after the cause is fixed).
     * The requester can never approve their own request, and the
     * approver must be an admin/super_admin - both enforced here,
     * not just by hiding the button.
     *
     * M-9 (2026-12-07): poora approve ek transaction mein hai,
     * row lock (lockForUpdate) ke saath. Do admin ek hi waqt
     * approve karein to doosra lock ka intezar karta hai, phir
     * status andar dobara check hota hai - pehle wala approve
     * kar chuka hota hai to doosre ko 'already decided' milta
     * hai. Lock ke baghair dono request ko pending dekh kar dono
     * execute kar dete (backup restore do dafa chalta, employee
     * do dafa delete hota). Execution ka error aaye to request
     * pending rehti hai; executor throw kare to transaction
     * rollback karta hai, aadha kaam persist nahi hota.
     */
    public function approveBy(User $approver): ?string
    {
        return DB::transaction(function () use ($approver) {
            $locked = static::query()->lockForUpdate()->findOrFail($this->getKey());

            if (! $locked->isPending()) {
                return 'This request was already decided.';
            }
            if (! $approver->isActiveAccount() || ! $approver->isAdmin()) {
                return 'Only an admin or super_admin can approve requests.';
            }
            if ((int) $approver->id === (int) $locked->requester_id) {
                return 'You requested this action - a second admin must approve it. You can never approve your own request.';
            }

            $error = app(ApprovalExecutor::class)->execute($locked, $approver);
            if ($error !== null) {
                return $error;
            }

            $locked->approver_id = $approver->id;
            $locked->status = 'approved';
            $locked->decided_at = now();
            $locked->save();

            AuditLog::record('approval.approved', $locked, ['status' => 'pending'], [
                'action' => $locked->action,
                'description' => $locked->description,
                'requested_by' => $locked->requester?->email,
                'approved_by' => $approver->email,
            ]);

            // Is instance par bhi naya status likho, taake caller
            // ($approval->status / executionOutcome) approve ke
            // baad purani values na parhe.
            $this->setRawAttributes($locked->getAttributes());
            $this->executionOutcome = $locked->executionOutcome;

            return null;
        });
    }

    /**
     * Reject: the action never applies; the target is untouched.
     *
     * Q2 fix (security audit, 2026-12-08): approveBy() jaisa hi
     * shape - poora reject ek transaction mein hai, row lock
     * (lockForUpdate) ke saath, aur status lock ke ANDAR dobara
     * check hota hai. Pehle plain check-then-save tha: do concurrent
     * reject dono ko pending dekh kar dono audit row likh dete the.
     * Ab doosre ko 'already decided' milta hai. Reject kuch execute
     * NAHI karta, is liye nuksan sirf do audit rows thi, phir bhi
     * approve jaisa hona chahiye.
     */
    public function rejectBy(User $approver, ?string $note = null): ?string
    {
        return DB::transaction(function () use ($approver, $note) {
            $locked = static::query()->lockForUpdate()->findOrFail($this->getKey());

            if (! $locked->isPending()) {
                return 'This request was already decided.';
            }
            if (! $approver->isActiveAccount() || ! $approver->isAdmin()) {
                return 'Only an admin or super_admin can reject requests.';
            }
            if ((int) $approver->id === (int) $locked->requester_id) {
                return 'You requested this action - a second admin must decide it. You can never decide your own request.';
            }

            $locked->approver_id = $approver->id;
            $locked->status = 'rejected';
            $locked->decision_note = $note;
            $locked->decided_at = now();
            $locked->save();

            AuditLog::record('approval.rejected', $locked, ['status' => 'pending'], [
                'action' => $locked->action,
                'description' => $locked->description,
                'requested_by' => $locked->requester?->email,
                'rejected_by' => $approver->email,
                'decision_note' => $note,
            ]);

            // Is instance par bhi naya status likho, taake caller
            // ($approval->status) reject ke baad purani values na parhe.
            $this->setRawAttributes($locked->getAttributes());

            return null;
        });
    }
}
