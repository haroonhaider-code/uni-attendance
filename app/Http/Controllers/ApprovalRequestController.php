<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Maker-checker queue (Haroon, 2026-12-06, Phase 3): the pending
 * approvals list. Admin / super_admin only (gate `view-approvals`).
 *
 * A sensitive action (employee delete, backup restore, overtime
 * approve) lands here as a pending request when the first admin
 * asks for it - it does NOT apply until a SECOND admin approves
 * it. The requester can never approve (or reject) their own
 * request - ApprovalRequest::approveBy / rejectBy enforce that,
 * not just the hidden button. Both steps are audited, and the
 * underlying action audits itself when it executes.
 */
class ApprovalRequestController extends Controller
{
    public function index(): View
    {
        Gate::authorize('view-approvals');

        return view('approvals.index', [
            'pending' => ApprovalRequest::pendingList(),
            'decided' => ApprovalRequest::query()
                ->with(['requester.employee', 'approver'])
                ->where('status', '!=', 'pending')
                ->orderByDesc('decided_at')
                ->limit(20)
                ->get(),
        ]);
    }

    public function approve(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        Gate::authorize('view-approvals');

        $error = $approval->approveBy($request->user());
        if ($error !== null) {
            return back()->withErrors(['approval' => $error]);
        }

        // M-6 (2026-12-07): restore queue hua ho to "Approved and
        // applied" jhoot hai - queue worker ke baghair restore
        // chalta hi nahi. 'queued' par wahi likho jo hua hai:
        // approved, restore queued. 'applied' par hi "applied"
        // likho. (Flash message hai, Blade text nahi.)
        if ($approval->executionOutcome === 'queued') {
            return redirect()->route('approvals.index')
                ->with('success', 'Approved - restore queued: '.$approval->description.' (the restore runs when the queue worker picks it up).');
        }

        return redirect()->route('approvals.index')
            ->with('success', 'Approved and applied: '.$approval->description);
    }

    public function reject(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        Gate::authorize('view-approvals');

        $data = $request->validate([
            'decision_note' => 'nullable|string|max:500',
        ]);

        $error = $approval->rejectBy($request->user(), $data['decision_note'] ?? null);
        if ($error !== null) {
            return back()->withErrors(['approval' => $error]);
        }

        return redirect()->route('approvals.index')
            ->with('success', 'Rejected: '.$approval->description.' - nothing was changed.');
    }
}
