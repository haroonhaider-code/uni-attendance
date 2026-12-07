<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Edit Login: {{ $user->name }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">Change login details, role, link or password.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <p class="mb-4 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800">Each section below saves separately. Use its own button. Jump to: <a href="#update-login" class="font-semibold underline">Update Login</a> &middot; <a href="#extra-rights" class="font-semibold underline">Extra Rights</a> &middot; <a href="#acting-head" class="font-semibold underline">Acting Head</a> &middot; <a href="#apply-template" class="font-semibold underline">Apply role template</a></p>

                <form method="POST" action="{{ route('users.update', $user) }}" id="update-login" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <p class="text-xs text-slate-600">* Required</p>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name *</label>
                        <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">Email *</label>
                        <input type="email" id="email" name="email" value="{{ old('email', $user->email) }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Link to Employee</label>
                        <select id="employee_id" name="employee_id" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            <option value="">-- No link (login only) --</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id', $user->employee_id) == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }}): {{ ['employee' => 'Employee', 'hr' => 'HR', 'it' => 'IT', 'department_manager' => 'Department Head', 'admin' => 'Admin', 'super_admin' => 'Super Admin'][$e->role] ?? $e->role }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="role" class="block text-sm font-medium text-slate-700">Role *</label>
                        <select id="role" name="role" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            <option value="employee" {{ old('role', $user->role) == 'employee' ? 'selected' : '' }}>Employee</option>
                            <option value="hr" {{ old('role', $user->role) == 'hr' ? 'selected' : '' }}>HR</option>
                            <option value="it" {{ old('role', $user->role) == 'it' ? 'selected' : '' }}>IT</option>
                            {{-- Round 6 (Panel Round 5 note): privileged roles are
                                 super_admin-only to assign. Hidden from a plain
                                 admin (same current-value rule as employees/edit:
                                 the existing privileged role stays visible but
                                 disabled, with a hidden input submitting it back
                                 unchanged so validation still passes). --}}
                            @if(auth()->user()->isSuperAdmin())
                            <option value="department_manager" {{ old('role', $user->role) == 'department_manager' ? 'selected' : '' }}>Department Head</option>
                            <option value="admin" {{ old('role', $user->role) == 'admin' ? 'selected' : '' }}>Admin</option>
                            <option value="super_admin" {{ old('role', $user->role) == 'super_admin' ? 'selected' : '' }}>Super Admin</option>
                            @elseif(in_array($user->role, ['department_manager', 'admin', 'super_admin'], true))
                            <option value="{{ $user->role }}" selected disabled>{{ ['department_manager' => 'Department Head', 'admin' => 'Admin', 'super_admin' => 'Super Admin'][$user->role] ?? $user->role }} (only a super_admin can change this role)</option>
                            @endif
                        </select>
                        @if(! auth()->user()->isSuperAdmin() && in_array($user->role, ['department_manager', 'admin', 'super_admin'], true))
                        <input type="hidden" name="role" value="{{ $user->role }}">
                        @endif
                        <p class="mt-1 text-xs text-slate-600">Effective role is {{ $user->effectiveRole() }} (higher of login role and linked employee role). You cannot demote your own login, and the last admin can never be demoted. The server enforces both.</p>
                        {{-- Two-step approval (2026-12-04, P1-2): a Department Head
                             must stay linked to an employee who belongs to a
                             department. Without one the account sees nothing and
                             cannot approve, and the form refuses to save it. --}}
                        <p class="mt-1 text-xs text-slate-600">Department Head (department_manager): needs a linked employee in a department.</p>
                        @if($user->effectiveRole() === 'department_manager' && (! $user->employee_id || ! $user->employee || ! $user->employee->department_id))
                        <div class="mt-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            Warning: this Department Head has no linked employee in a department. The account currently sees nothing and cannot approve. Link it to an employee who belongs to a department before saving.
                        </div>
                        @endif
                        @if($user->effectiveRole() !== $user->role)
                        <div class="mt-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            Warning: this login's effective role ({{ $user->effectiveRole() }}) comes from the linked employee record, not from the login role above ({{ $user->role }}). Saving a lower login role will also lower the linked employee record. Only a super_admin can lower an admin role held on the employee record.
                        </div>
                        @endif
                    </div>

                    <div class="border-t border-slate-100 pt-4">
                        <h3 class="text-lg font-semibold text-slate-900">Reset password</h3>
                        {{-- C22: yeh inline reset hai. Apna current password de kar is login ka password yahin se badlo. Agar user apna password bhool gaya ho to Users list wale dedicated Reset Password page se reset karo. --}}
                        <p class="mt-0.5 text-xs text-slate-600">Change this login's password from here. Leave blank to keep the current password. If the person has forgotten their password, use the <a href="{{ route('users.reset-password', $user) }}" class="font-semibold text-sky-700 hover:text-sky-800 underline">dedicated Reset Password page</a> instead.</p>
                        <div class="mt-3 space-y-4">
                            <div>
                                <label for="current_password" class="block text-sm font-medium text-slate-700">Your current password</label>
                                <input type="password" id="current_password" name="current_password" autocomplete="current-password" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                                <p class="mt-1 text-xs text-slate-600">Required when you demote an admin/super_admin or reset this login's password. A step-up check so a stolen session cannot do either.</p>
                            </div>
                            <div>
                                <label for="new_password" class="block text-sm font-medium text-slate-700">New Password</label>
                                <input type="password" id="new_password" name="new_password" autocomplete="new-password" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                                <p class="mt-1 text-xs text-slate-600">Minimum 12 characters, with letters and numbers.</p>
                                <x-password-checklist input="new_password" />
                            </div>
                            <div>
                                <label for="new_password_confirmation" class="block text-sm font-medium text-slate-700">Confirm New Password</label>
                                <input type="password" id="new_password_confirmation" name="new_password_confirmation" autocomplete="new-password" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                                <p class="mt-1 text-xs text-slate-600">Minimum 12 characters, with letters and numbers.</p>
                            </div>
                        </div>
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Update Login</button>
                        <a href="{{ route('users.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 self-center">Cancel</a>
                    </div>
                </form>

                {{-- Per-user rights (Haroon, 2026-12-06): extra rights
                     for THIS person only. Super_admin only, and only
                     for employee / hr / it / department_manager
                     targets. Admin / super_admin targets get no
                     section at all; a non-super_admin editor never
                     sees it (the POST route 403s them too). --}}
                @if(auth()->user()->isSuperAdmin() && in_array($user->effectiveRole(), \App\Models\UserPermission::ROLES, true))
                <div id="extra-rights" class="border-t border-slate-100 pt-4 mt-6">
                    @if($checklist === [])
                    <p class="text-sm text-slate-600">No extra rights available. HR already holds them all.</p>
                    @else
                    <h3 class="text-lg font-semibold text-slate-900">Extra Rights (per user)</h3>
                    <p class="mt-0.5 text-xs text-slate-600">Extra rights for this person only. Other users with the same role are not affected. A tick adds a right this person does not have by role; it can never remove a right the role already has. Untick to take an extra right back.</p>
                    <form method="POST" action="{{ route('users.permissions.update', $user) }}" class="mt-4 space-y-4">
                        @csrf
                        @foreach ($checklist as $permission => $meta)
                            <div class="rounded-lg bg-slate-50 px-3.5 py-3 ring-1 ring-inset ring-slate-200">
                                <label class="inline-flex items-start">
                                    <input type="hidden" name="permissions[{{ $permission }}]" value="0">
                                    <input type="checkbox" name="permissions[{{ $permission }}]" value="1" {{ old('permissions.'.$permission, $grants[$permission] ?? false) ? 'checked' : '' }} class="mt-0.5 rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                                    <span class="ml-2 text-sm font-semibold text-slate-900">{{ $meta['label'] }}</span>
                                </label>
                                <p class="ml-7 mt-1 text-sm text-slate-600">{{ $meta['description'] }}</p>
                            </div>
                        @endforeach
                        <div>
                            <label for="expires_at" class="block text-sm font-medium text-slate-700">These rights expire on (optional)</label>
                            <input type="date" id="expires_at" name="expires_at" value="{{ old('expires_at', $grantsExpiry) }}" min="{{ now()->toDateString() }}" class="mt-1 block w-full sm:w-64 border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            <p class="mt-1 text-xs text-slate-600">Leave empty for no expiry. A right stops working the day after its expiry date. The gate treats an expired grant as not granted, and it stops showing as an extra right.</p>
                        </div>
                        <div class="flex items-center gap-4">
                            <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Save Extra Rights</button>
                        </div>
                    </form>
                    @endif
                </div>

                {{-- Acting Head delegation (Haroon, 2026-12-06, Phase 3):
                     temporarily give this person a Department Head's
                     rights for one department, until an expiry date.
                     Granting / revoking is super_admin only. --}}
                <div id="acting-head" class="border-t border-slate-100 pt-4 mt-6">
                    <h3 class="text-lg font-semibold text-slate-900">Acting Head (temporary delegation)</h3>
                    <p class="mt-0.5 text-xs text-slate-600">While active, this person can approve leaves, view employees and decide corrections / shift changes for the delegated department. And manage the guard roster when the department is Security. Rights stop working the day after the expiry date, or when you revoke the delegation.</p>
                    @if($delegations->isNotEmpty())
                        <ul class="mt-3 space-y-2">
                            @foreach($delegations as $delegation)
                                <li class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200 text-sm">
                                    <span>
                                        <strong>{{ $delegation->department?->name ?? 'Not available' }}</strong> until {{ $delegation->expires_at?->toDateString() }}
                                        @if($delegation->isActive())
                                            <span class="ml-1 inline-flex items-center rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">Active</span>
                                        @elseif($delegation->revoked_at)
                                            <span class="ml-1 inline-flex items-center rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">Revoked</span>
                                        @else
                                            <span class="ml-1 inline-flex items-center rounded-full bg-slate-200 px-2 py-0.5 text-xs font-semibold text-slate-700">Expired</span>
                                        @endif
                                        <span class="block text-xs text-slate-500">Granted by {{ $delegation->grantedBy?->email ?? 'Not available' }} on {{ $delegation->created_at?->toDateString() }}</span>
                                    </span>
                                    @if($delegation->isActive())
                                        <form method="POST" action="{{ route('delegations.revoke', $delegation) }}" class="shrink-0">
                                            @csrf
                                            <button type="submit" class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-red-700 shadow-sm ring-1 ring-inset ring-red-200 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500" onclick="return confirm('Revoke this delegation now?')">Revoke</button>
                                        </form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <form method="POST" action="{{ route('users.delegations.store', $user) }}" class="mt-4 grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                        @csrf
                        <div>
                            <label for="department_id" class="block text-sm font-medium text-slate-700">Department</label>
                            <select id="department_id" name="department_id" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                                <option value="">Choose a department…</option>
                                @foreach($departments as $department)
                                    <option value="{{ $department->id }}">{{ $department->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="delegation_expires_at" class="block text-sm font-medium text-slate-700">Expires on</label>
                            <input type="date" id="delegation_expires_at" name="expires_at" required min="{{ now()->toDateString() }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        </div>
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Grant delegation</button>
                    </form>
                </div>

                {{-- Role templates (Haroon, 2026-12-06, Phase 3): apply
                     a one-click preset to this person. It sets their
                     role, writes the role-level toggles for that role
                     (so they apply to EVERYONE with the role), and
                     replaces their extra rights with the template's
                     grants. Manage templates on the Role Rights page. --}}
                @if($templates->isNotEmpty())
                <div id="apply-template" class="border-t border-slate-100 pt-4 mt-6">
                    <h3 class="text-lg font-semibold text-slate-900">Apply role template</h3>
                    <p class="mt-0.5 text-xs text-slate-600">Sets this person's role to the template's role and grants its rights in one click. Admin and super_admin logins cannot take a template.</p>
                    <form method="POST" action="{{ route('users.apply-template', $user) }}" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf
                        <div>
                            <label for="template_id" class="block text-sm font-medium text-slate-700">Template</label>
                            <select id="template_id" name="template_id" required class="mt-1 block w-full sm:w-72 border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                                <option value="">Choose a template…</option>
                                @foreach($templates as $template)
                                    <option value="{{ $template->id }}">{{ $template->name }} ({{ \App\Http\Controllers\RoleRightsController::ROLE_LABELS[$template->role] ?? $template->role }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="w-full rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            Warning: the role-level part of the template applies to everyone with that role. Not just this person.
                        </div>
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Apply template</button>
                    </form>
                </div>
                @endif
                @endif

            </div>
        </div>
    </div>
</x-app-layout>
