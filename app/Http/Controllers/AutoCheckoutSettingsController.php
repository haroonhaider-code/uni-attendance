<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\AutoCheckoutSetting;
use App\Models\Shift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Auto Check-Out Settings (Haroon, 2026-12-04): the global switch.
 *
 * - Admin-only page (gate `manage-auto-checkout`).
 * - DEFAULT IS OFF: with no row (or is_enabled = false) the
 *   `attendance:auto-checkout` command does nothing, anywhere.
 * - Turning it ON is only half the switch: each shift must ALSO
 *   opt in on its own edit page (shifts.auto_checkout_enabled),
 *   so no shift is ever auto-checked-out by surprise.
 * - Grace (minutes after shift end, default 0) applies to shifts
 *   that do not set their own grace. The recorded punch time IS
 *   end + grace, and the punch is marked source 'auto' — never a
 *   biometric punch.
 * - Saving is audit-logged (auto_checkout.settings_updated).
 */
class AutoCheckoutSettingsController extends Controller
{
    public function index(): View
    {
        Gate::authorize('manage-auto-checkout');

        return view('auto-checkout-settings.index', [
            'settings' => AutoCheckoutSetting::effective(),
            'shifts' => Shift::withCount('employees')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('manage-auto-checkout');

        $validated = $request->validate([
            'is_enabled' => 'nullable|boolean',
            // F69: grace OFF hone par bhi lazmi tha — band feature ke liye number mangna bekaar tha. Ab khaali chhoro to purani value rehti hai.
            'grace_minutes' => 'nullable|integer|min:0|max:180',
        ]);

        $old = AutoCheckoutSetting::effective();
        $row = AutoCheckoutSetting::singleton();
        $row->update([
            'is_enabled' => $request->boolean('is_enabled'),
            'grace_minutes' => $validated['grace_minutes'] ?? $row->grace_minutes,
        ]);

        AuditLog::record('auto_checkout.settings_updated', $row, $old, AutoCheckoutSetting::effective());

        $state = $row->is_enabled ? 'ON' : 'OFF';

        return back()->with('success', "Auto check-out is now {$state} globally. Shifts must still opt in on their own edit page — no shift changes until it does.");
    }
}
