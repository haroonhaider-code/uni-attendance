<?php
// Apna profile dekhne, badalne, photo lagane aur account delete karne ka controller.
namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\ProfilePhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

/**
 * Apna profile dekhne, badalne, photo lagane aur account delete karne ka controller.
 */
class ProfileController extends Controller
{
    /**
     * User ka profile form dikhata hai (profile.edit view).
     */
    public function edit(Request $request): View
    {
        $user = $request->user();
        // Aakhri super_admin ko account delete karne se PEHLE form mein warn karna chahiye —
        // server guard (destroy()) mana kar hi deta hai, lekin form mein koi ishara nahi tha.
        // Is ke liye maujooda otherSuperAdminExists() helper istemal hota hai.
        // (Yeh check sirf warning ke liye hai; asli rok destroy() mein hai.)
        $isLastSuperAdmin = $user->isSuperAdmin() && ! $this->otherSuperAdminExists($user);

        return view('profile.edit', [
            'user' => $user,
            'isLastSuperAdmin' => $isLastSuperAdmin,
        ]);
    }

    /**
     * Profile ki maloomat update karta hai — naam/email khud nahi badle ja sakte (neeche dekhein).
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $old = $user->only(['name', 'email']);

        $user->fill($request->validated());

        // KOI apni login identity profile form se nahi badal sakta — na Admin / HR /
        // IT, na Department Manager. DM yahan apna naam/email badal sakta tha, jab ke
        // EmployeeController /employees/{id} self-edit par naam/email/shift wapas kar deta hai —
        // to PATCH /profile employee-record self-edit lock ka bypass ban gaya tha. Identity
        // sirf employee edit path se badalti hai (Admin/HR/IT, ya DM kisi aur ke liye
        // apne department mein) — kabhi apne profile form se nahi.
        // Yeh fill() ke BAAD chalta hai jaan boojh kar: fill() pehle set ki hui values
        // overwrite kar deta. Sirf naam/email wapas kiye jate hain — email_notifications
        // ki pasand abhi bhi user ki apni hai, woh yahan badal sakta hai.
        // Naam/email force-back karna hi is bypass ko band karta hai.
        // Employee record ka self-edit lock sirf employee edit path se khulta hai.
        // Apni identity badalni ho to Admin/HR se rabta karein.
        // Is liye profile form se sirf notification pasand badalti hai, identity nahi.
        $user->name = $old['name'];
        $user->email = $old['email'];

        // Purana isDirty('email') check dead code tha — naam/email oopar hi saved values
        // par wapas kar diye jate hain, to email yahan kabhi dirty ho hi nahi sakta
        // aur email_verified_at kabhi (sahi tareeqe se) clear nahi hota tha. Hata diya gaya;
        // identity badalni ho to employee edit path istemal hota hai.
        // Yeh safai is liye hai taake dead code aane wale ko gumrah na kare.
        $user->save();

        // Profile update audit hota hai (sirf naam/email — password hash kabhi nahi).
        // Audit mein sirf woh likha jata hai jo badla ho.
        AuditLog::record('profile.updated', $user, $old, $user->only(['name', 'email']));

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Apni profile photo upload karta hai (My Record check, 2026-12-04):
     * route maujood tha (POST /profile/photo) lekin method NAHI tha —
     * form submit karne par 500 aata tha. JPG/PNG/WebP, max 2 MB.
     * Sirf saada tasveer, kabhi fingerprint/biometric image nahi. Linked
     * employee record bhi sync rehta hai (wahi file), taake photo har
     * jagah nazar aaye — nav, dashboards, employee lists.
     */
    public function updatePhoto(Request $request): RedirectResponse
    {
        $request->validate(['photo' => array_merge(['required'], ProfilePhotoService::rules())]);

        $user = $request->user();
        // Dono purane paths delete karein (user + linked employee, deduplicated) —
        // jab dono alag ho gaye hon to employee wali file har replace par orphan reh jati thi.
        // Purani file tab hi delete hoti hai jab woh nayi file se alag ho.
        $oldUserPath = $user->photo_path;
        $oldEmployeePath = $user->employee?->photo_path;

        $path = ProfilePhotoService::store($request->file('photo'), 'user', (int) $user->id);

        // Dono saves AIK transaction mein hote hain, taake beech mein fail hone par
        // users.photo_path aur employees.photo_path phir kabhi alag na ho jayen.
        // Transaction is liye hai taake photo ya dono jagah badle, ya kahin nahi.
        DB::transaction(function () use ($user, $path) {
            $user->photo_path = $path;
            $user->save();

            if ($user->employee) {
                $user->employee->photo_path = $path;
                $user->employee->save();
            }
        });

        foreach (array_unique(array_filter([$oldUserPath, $oldEmployeePath])) as $stale) {
            if ($stale !== $path) {
                ProfilePhotoService::delete($stale);
            }
        }

        AuditLog::record('profile.photo_updated', $user, ['photo_path' => $oldUserPath], ['photo_path' => $path]);

        return Redirect::route('profile.edit')->with('status', 'profile-photo-updated');
    }

    /**
     * Apni profile photo hatata hai (updatePhoto wala hi missing-method 500 —
     * DELETE /profile/photo ka bhi koi method nahi tha).
     * Photo hatne par wapas initials dikhte hain. Linked employee record bhi clear hota hai.
     */
    public function removePhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        $oldPath = $user->photo_path;
        // Employee wali file bhi — wahi drift orphan jo updatePhoto mein tha (oopar dekhein).
        // Dono paths deduplicate karke delete hote hain.
        $oldEmployeePath = $user->employee?->photo_path;

        DB::transaction(function () use ($user) {
            $user->photo_path = null;
            $user->save();

            if ($user->employee) {
                $user->employee->photo_path = null;
                $user->employee->save();
            }
        });

        foreach (array_unique(array_filter([$oldPath, $oldEmployeePath])) as $stale) {
            ProfilePhotoService::delete($stale);
        }

        AuditLog::record('profile.photo_removed', $user, ['photo_path' => $oldPath], ['photo_path' => null]);

        return Redirect::route('profile.edit')->with('status', 'profile-photo-removed');
    }

    /**
     * Apna account delete karta hai — lekin linked employee ho to mana kar deta hai (neeche dekhein).
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        // SAFE DEFAULT (Role Testing Round 3, R-2 — Haroon veto kar sakta hai): jis login se
        // employee record jura ho, woh khud ko delete NAHI kar sakta. Login delete hone par
        // employee record orphan reh jata hai — attendance, leaves aur balances bina login
        // ke aur bina admin approval ke. Is ki bajaye Admin employee ko deactivate karta hai.
        // Jin ka koi linked employee record nahi, woh apna login pehle ki tarah delete
        // kar sakte hain. Mana ki gayi koshish audit hoti hai.
        // Yeh default is liye hai taake ghalti se koi employee ka record be-login na ho jaye.
        // Deactivate karna delete se mehfooz hai — history rehti hai.
        if ($user->employee) {
            AuditLog::record('profile.delete_refused', $user, $user->only(['id', 'name', 'email']), null);

            return back()->withErrors(
                ['password' => 'Your login is linked to an employee record — you cannot delete it yourself. Ask an admin to deactivate the employee instead.'],
                'userDeletion'
            );
        }

        // Registration band hai aur seeder koi User nahi banata: agar ye
        // akhri user hai to delete rok do, warna dobara login ka koi
        // rasta nahi bachta (permanent lockout).
        if (User::count() <= 1) {
            return back()->withErrors(
                ['password' => 'You are the last user — you cannot delete your account.'],
                'userDeletion'
            );
        }

        // Purana check sirf AAKHRI USER ko rokta tha. Agar aur (ghair-admin) users hon to
        // AKELA admin phir bhi apna account delete kar sakta tha aur system mein koi
        // admin hi na bachta. Woh bhi rok diya gaya. (users.role maujood hai — dekhein
        // User model effectiveRole(); purana comment jo is se inkar karta tha, ghalat tha.
        // Linked Employee jis ka admin role ho, woh bhi admin gina jata hai,
        // kyun ke effectiveRole() dono mein se ooncha role leta hai.)
        // Aakhri admin ko hamesha pehle kisi aur ko admin banana hota hai.
        if ($user->isAdmin() && ! $this->otherAdminExists($user)) {
            return back()->withErrors(
                ['password' => 'You are the last admin — make someone else an admin first, then delete your account.'],
                'userDeletion'
            );
        }

        // super_admin ko APNA alag guard chahiye. Oopar wala otherAdminExists() check
        // kisi bhi saada admin ke hone par pass ho jata hai — to aakhri super_admin
        // khud ko delete karke ZERO super_admin chhor sakta tha, jis ke baad koi
        // admin bana ya promote nahi kar sakta (EmployeeController ko isSuperAdmin() chahiye).
        // super_admin apna profile sirf tab delete kar sakta hai jab koi aur
        // super_admin baqi ho.
        // Yeh guard is liye hai taake system mein hamesha kam se kam aik super_admin rahe.
        if ($user->isSuperAdmin() && ! $this->otherSuperAdminExists($user)) {
            return back()->withErrors(
                ['password' => 'You are the last super_admin — make someone else a super_admin first, then delete your account.'],
                'userDeletion'
            );
        }

        AuditLog::record('profile.deleted', $user, $user->only(['id', 'name', 'email']), null);

        // My Record check (2026-12-04): login delete hone par uski photo file storage mein orphan nahi rehni chahiye.
        // Photo pehle delete hoti hai, phir login.
        ProfilePhotoService::delete($user->photo_path);

        // Purana demote-orphan block yahan se hata diya gaya — woh unreachable dead
        // code tha. Linked employee oopar hi profile.delete_refused ke saath wapas
        // chala jata hai, to yahan pahunchte waqt $user->employee hamesha null hota hai
        // aur demote kabhi chal hi nahi sakta tha. Is raste par demote ki zaroorat hi
        // nahi hai: linked accounts ko delete se seedha mana kar diya jata hai
        // (admin deactivation hi supported tareeqa hai), to self-delete se koi
        // orphan privileged role peeche nahi reh sakta. (UserController::destroy()
        // aur EmployeeController admin raste par linked role demote karte hain.)
        // Dead code hatana is liye zaroori tha taake aane wala gumrah na ho.
        // Linked account ka delete hamesha oopar wale guard par rukta hai.
        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /** True jab koi DOOSRA login abhi bhi system ko administer kar sakta ho. */
    protected function otherAdminExists(User $user): bool
    {
        return User::where('id', '!=', $user->id)
            ->where(function ($query) {
                $query->whereIn('role', ['admin', 'super_admin'])
                    ->orWhereHas('employee', function ($employeeQuery) {
                        $employeeQuery->whereIn('role', ['admin', 'super_admin']);
                    });
            })
            ->exists();
    }

    /**
     * True jab koi DOOSRA login abhi bhi super_admin ho (users.role ya linked
     * Employee.role — effective role, wahi jo otherAdminExists mein hai, lekin
     * sirf super_admin ke liye).
     */
    protected function otherSuperAdminExists(User $user): bool
    {
        return User::where('id', '!=', $user->id)
            ->where(function ($query) {
                $query->where('role', 'super_admin')
                    ->orWhereHas('employee', function ($employeeQuery) {
                        $employeeQuery->where('role', 'super_admin');
                    });
            })
            ->exists();
    }
}
