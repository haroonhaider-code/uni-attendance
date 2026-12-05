<?php
// Auto check-out ki global setting — shift khatam hone par khud check-out lagana hai ya nahi.
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\AutoCheckoutSetting;
use App\Models\Shift;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Auto Check-Out Settings (Haroon, 2026-12-04) — global switch.
 *
 * - Sirf Admin ka page hai (gate manage-auto-checkout).
 * - Default OFF hai: koi row na ho ya is_enabled false ho to
 *   attendance:auto-checkout command kahin kuch nahi karta.
 * - ON karna aadha switch hai: har shift ko APNI edit page par
 *   alag se opt-in karna hota hai (shifts.auto_checkout_enabled),
 *   taake kisi shift ka check-out achanak khud na lag jaye.
 * - Grace (shift khatam hone ke baad ke minute, default 0) un shifts
 *   par lagti hai jinki apni grace nahi. Punch ka waqt end + grace
 *   hota hai, aur punch source 'auto' likha jata hai — kabhi biometric nahi.
 * - Grace 0 se 180 minute ke beech hoti hai.
 * - Save karna audit log mein likha jata hai (auto_checkout.settings_updated).
 */
class AutoCheckoutSettingsController extends Controller
{
    /**
     * Auto check-out ki global setting dikhata hai, saath mein har shift aur uske employees ki tadad.
     */
    public function index(): View
    {
        Gate::authorize('manage-auto-checkout');
        // Global setting + har shift ke saath uske employees ki tadad dikhayi jati hai.
        return view('auto-checkout-settings.index', [
            'settings' => AutoCheckoutSetting::effective(),
            'shifts' => Shift::withCount('employees')->orderBy('name')->get(),
        ]);
    }

    /**
     * Global auto check-out setting save karta hai (ON/OFF + grace); save karna audit hota hai.
     */
    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('manage-auto-checkout');
        // Sirf Admin; grace 0 se 180 minute ke beech honi chahiye.
        $validated = $request->validate([
            'is_enabled' => 'nullable|boolean',
            'grace_minutes' => 'required|integer|min:0|max:180',
        ]);

        $old = AutoCheckoutSetting::effective();
        $row = AutoCheckoutSetting::singleton();
        $row->update([
            'is_enabled' => $request->boolean('is_enabled'),
            'grace_minutes' => (int) $validated['grace_minutes'],
        ]);
        // Purani aur nayi setting audit mein likhi jati hai — kis ne kab badla.
        AuditLog::record('auto_checkout.settings_updated', $row, $old, AutoCheckoutSetting::effective());

        $state = $row->is_enabled ? 'ON' : 'OFF';

        return back()->with('success', "Auto check-out is now {$state} globally. Shifts must still opt in on their own edit page — no shift changes until it does.");
    }
}
