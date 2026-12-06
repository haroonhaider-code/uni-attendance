<?php

namespace App\Models;

use App\Services\ApprovalExecutor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Maker-checker (Haroon, 2026-12-06, Phase 3): a sensitive action
 * is REQUESTED by one admin and only APPLIES when a second admin
 * (admin/super_admin, never the requester) approves it.
 *
 * Covered actions (see ApprovalExecutor for the exact hooks):
 *   employee.delete   — delete an employee record
 *   backup.restore    — restore the database from a backup file
 *   overtime.approve  — approve an overtime entry (payroll-affecting)
 *
 * NOT covered: encashment mark-paid/mark-unpaid and encashment
 * settings — their execution paths are long controller methods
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

    protected $fillable = [
        'action',
        'requester_id',
        'approver_id',
        'status',
        'target_type',
        'target_id',
        'description',
        'payload',
        'decision_note',
        'decided_at',
    ];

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
     * File a request. The action does NOT apply here — only the
     * row is created, and the request is audited. Execution happens
     * in approveBy(), by a second admin.
     */
    public static function request(string $action, User $requester, string $description, array $payload = [], ?string $targetType = null, ?int $targetId = null): self
    {
        $request = static::create([
            'action' => $action,
            'requester_id' => $requester->id,
            'status' => 'pending',
            'description' => $description,
            'payload' => $payload,
            'target_type' => $targetType,
            'target_id' => $targetId,
        ]);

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
     * approver must be an admin/super_admin — both enforced here,
     * not just by hiding the button.
     */
    public function approveBy(User $approver): ?string
    {
        if (! $this->isPending()) {
            return 'This request was already decided.';
        }
        if (! $approver->isActiveAccount() || ! $approver->isAdmin()) {
            return 'Only an admin or super_admin can approve requests.';
        }
        if ((int) $approver->id === (int) $this->requester_id) {
            return 'You requested this action — a second admin must approve it. You can never approve your own request.';
        }

        $error = app(ApprovalExecutor::class)->execute($this, $approver);
        if ($error !== null) {
            return $error;
        }

        $this->approver_id = $approver->id;
        $this->status = 'approved';
        $this->decided_at = now();
        $this->save();

        AuditLog::record('approval.approved', $this, ['status' => 'pending'], [
            'action' => $this->action,
            'description' => $this->description,
            'requested_by' => $this->requester?->email,
            'approved_by' => $approver->email,
        ]);

        return null;
    }

    /** Reject: the action never applies; the target is untouched. */
    public function rejectBy(User $approver, ?string $note = null): ?string
    {
        if (! $this->isPending()) {
            return 'This request was already decided.';
        }
        if (! $approver->isActiveAccount() || ! $approver->isAdmin()) {
            return 'Only an admin or super_admin can reject requests.';
        }
        if ((int) $approver->id === (int) $this->requester_id) {
            return 'You requested this action — a second admin must decide it. You can never decide your own request.';
        }

        $this->approver_id = $approver->id;
        $this->status = 'rejected';
        $this->decision_note = $note;
        $this->decided_at = now();
        $this->save();

        AuditLog::record('approval.rejected', $this, ['status' => 'pending'], [
            'action' => $this->action,
            'description' => $this->description,
            'requested_by' => $this->requester?->email,
            'rejected_by' => $approver->email,
            'decision_note' => $note,
        ]);

        return null;
    }
}
