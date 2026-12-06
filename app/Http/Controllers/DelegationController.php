<?php

namespace App\Http\Controllers;

use App\Models\Delegation;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Acting Head / temporary delegation (Haroon, 2026-12-06, Phase 3).
 * super_admin only (gate `manage-delegations`).
 *
 * Grant: pick a department + an expiry date for one user. The
 * delegation gives them that Head's rights (leave approve,
 * own-dept view, correction / shift-change decisions, Security
 * roster when the department is Security) until the expiry date
 * — enforced at the gate check, so an expired delegation simply
 * stops working. Revoke ends it early. Both steps are audited
 * (Delegation::grant / revoke).
 */
class DelegationController extends Controller
{
    public function store(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('manage-delegations');

        if ($user->isAdmin()) {
            return back()->withErrors(['delegation' => 'Admin and super_admin logins already hold every right — a delegation is for a non-admin user.']);
        }

        $data = $request->validate([
            'department_id' => 'required|integer|exists:departments,id',
            'expires_at' => 'required|date|after_or_equal:today',
        ]);

        $error = null;
        $delegation = Delegation::grant(
            $user,
            Department::findOrFail($data['department_id']),
            $data['expires_at'],
            $request->user(),
            $error
        );

        if ($delegation === null) {
            return back()->withErrors(['delegation' => $error ?? 'The delegation could not be granted.']);
        }

        return back()->with('success', 'Delegation granted: '.$user->email.' acts as Head of '.$delegation->department->name.' until '.$delegation->expires_at->toDateString().'.');
    }

    public function revoke(Request $request, Delegation $delegation): RedirectResponse
    {
        Gate::authorize('manage-delegations');

        if (! $delegation->isActive()) {
            return back()->withErrors(['delegation' => 'This delegation is no longer active (expired or already revoked).']);
        }

        $delegation->revoke($request->user());

        return back()->with('success', 'Delegation revoked — '.$delegation->user->email.' no longer acts as Head of '.$delegation->department->name.'.');
    }
}
