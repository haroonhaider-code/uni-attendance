<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaverChecklist;
use Illuminate\Http\Request;

/**
 * Leaver checklist tick (Haroon, 2026-12-06 — E2).
 *
 * Checklist ke AUTO items (photo, login) deactivation par code
 * karta hai. Sirf DEVICE TEMPLATE manual hai: koi Admin/HR K40 Pro
 * machine par ja kar fingerprint template delete kar ke yahan tick
 * karta hai. Sab items done hote hi checklist completed hoti hai.
 *
 * Yahan sirf device item tick/untick hota hai — photo + login AUTO
 * items yahan se tick NAHI hote (deactivation par code karta hai).
 * Yeh controller device se template DELETE bhi nahi karta — sirf
 * record rakhta hai ke machine par delete ho gaya.
 */
class LeaverChecklistController extends Controller
{
    public function update(Request $request, Employee $employee)
    {
        // Sirf Admin / HR — guard ya plain employee apni checklist
        // khud complete nahi kar sakta.
        $user = auth()->user();
        if (! $user || (! $user->isAdmin() && ! $user->isHr())) {
            abort(403, 'Only Admin or HR can update the leaver checklist.');
        }

        $data = $request->validate([
            'item' => 'required|string|in:device_template_deleted',
            'done' => 'required|boolean',
        ]);

        $checklist = $employee->leaverChecklist;
        if (! $checklist) {
            abort(404, 'No leaver checklist exists for this employee yet.');
        }

        if ($data['done']) {
            $checklist->markDone($data['item'], (int) $user->id);
        } else {
            // Un-tick: item wapas pending + checklist dobara open —
            // galti se tick hua ho to device step dobara karna
            // parega, is liye completed_at bhi saaf (checklist
            // dobara open hai, completed nahi).
            $items = $checklist->items ?? LeaverChecklist::defaultItems();
            $items[$data['item']] = ['done' => false, 'done_by' => null, 'done_at' => null];
            $checklist->items = $items;
            $checklist->status = 'open';
            $checklist->completed_at = null;
            $checklist->save();
        }

        AuditLog::record('employee.leaver_checklist_updated', $employee, null, [
            'item' => $data['item'],
            'done' => (bool) $data['done'],
            'status' => $checklist->fresh()->status,
        ]);

        return back()->with('success', 'Leaver checklist updated.');
    }
}
