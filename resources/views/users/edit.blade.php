<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Edit Login — {{ $user->name }}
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

                <form method="POST" action="{{ route('users.update', $user) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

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
                                <option value="{{ $e->id }}" {{ old('employee_id', $user->employee_id) == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }}) — {{ $e->role }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="role" class="block text-sm font-medium text-slate-700">Role *</label>
                        <select id="role" name="role" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            <option value="employee" {{ old('role', $user->role) == 'employee' ? 'selected' : '' }}>employee</option>
                            <option value="hr" {{ old('role', $user->role) == 'hr' ? 'selected' : '' }}>hr</option>
                            <option value="it" {{ old('role', $user->role) == 'it' ? 'selected' : '' }}>it</option>
                            {{-- Round 6 (Panel Round 5 note): privileged roles are
                                 super_admin-only to assign — hidden from a plain
                                 admin (same current-value rule as employees/edit:
                                 the existing privileged role stays visible but
                                 disabled, with a hidden input submitting it back
                                 unchanged so validation still passes). --}}
                            @if(auth()->user()->isSuperAdmin())
                            <option value="department_manager" {{ old('role', $user->role) == 'department_manager' ? 'selected' : '' }}>department_manager</option>
                            <option value="admin" {{ old('role', $user->role) == 'admin' ? 'selected' : '' }}>admin</option>
                            <option value="super_admin" {{ old('role', $user->role) == 'super_admin' ? 'selected' : '' }}>super_admin</option>
                            @elseif(in_array($user->role, ['department_manager', 'admin', 'super_admin'], true))
                            <option value="{{ $user->role }}" selected disabled>{{ $user->role }} (only a super_admin can change this role)</option>
                            @endif
                        </select>
                        @if(! auth()->user()->isSuperAdmin() && in_array($user->role, ['department_manager', 'admin', 'super_admin'], true))
                        <input type="hidden" name="role" value="{{ $user->role }}">
                        @endif
                        <p class="mt-1 text-xs text-slate-600">Effective role is {{ $user->effectiveRole() }} (higher of login role and linked employee role). You cannot demote your own login, and the last admin can never be demoted — the server enforces both.</p>
                        {{-- Two-step approval (2026-12-04, P1-2): a Department Head
                             must stay linked to an employee who belongs to a
                             department — without one the account sees nothing and
                             cannot approve, and the form refuses to save it. --}}
                        <p class="mt-1 text-xs text-slate-600">Department Head (department_manager): needs a linked employee in a department.</p>
                        @if($user->effectiveRole() === 'department_manager' && (! $user->employee_id || ! $user->employee || ! $user->employee->department_id))
                        <div class="mt-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            Warning: this Department Head has no linked employee in a department — the account currently sees nothing and cannot approve. Link it to an employee who belongs to a department before saving.
                        </div>
                        @endif
                        @if($user->effectiveRole() !== $user->role)
                        <div class="mt-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            Warning: this login's effective role ({{ $user->effectiveRole() }}) comes from the linked employee record, not from the login role above ({{ $user->role }}). Saving a lower login role will also lower the linked employee record — only a super_admin can lower an admin role held on the employee record.
                        </div>
                        @endif
                    </div>

                    <div class="border-t border-slate-100 pt-4">
                        <h3 class="text-lg font-semibold text-slate-900">Reset password</h3>
                        <p class="mt-0.5 text-xs text-slate-600">Leave blank to keep the current password.</p>
                        <div class="mt-3 space-y-4">
                            <div>
                                <label for="current_password" class="block text-sm font-medium text-slate-700">Your current password</label>
                                <input type="password" id="current_password" name="current_password" autocomplete="current-password" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                                <p class="mt-1 text-xs text-slate-600">Required when you demote an admin/super_admin or reset this login's password — a step-up check so a stolen session cannot do either.</p>
                            </div>
                            <div>
                                <label for="new_password" class="block text-sm font-medium text-slate-700">New Password</label>
                                <input type="password" id="new_password" name="new_password" autocomplete="new-password" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            </div>
                            <div>
                                <label for="new_password_confirmation" class="block text-sm font-medium text-slate-700">Confirm New Password</label>
                                <input type="password" id="new_password_confirmation" name="new_password_confirmation" autocomplete="new-password" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            </div>
                        </div>
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Update Login</button>
                        <a href="{{ route('users.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 self-center">Cancel</a>
                    </div>
                </form>

                {{-- Per-user rights (Haroon, 2026-12-06): extra rights
                     for THIS person only — super_admin only, and only
                     for employee / hr / it / department_manager
                     targets. Admin / super_admin targets get no
                     section at all; a non-super_admin editor never
                     sees it (the POST route 403s them too). --}}
                @if(auth()->user()->isSuperAdmin() && in_array($user->effectiveRole(), \App\Models\UserPermission::ROLES, true))
                <div class="border-t border-slate-100 pt-4 mt-6">
                    <h3 class="text-lg font-semibold text-slate-900">Extra Rights (per user)</h3>
                    <p class="mt-0.5 text-xs text-slate-600">Extra rights for this person only — other users with the same role are not affected. A tick adds a right this person does not have by role; it can never remove a right the role already has. Untick to take an extra right back.</p>
                    @if($checklist === [])
                    <p class="mt-3 text-sm text-slate-600">HR already holds every grantable right (Employees list, Leave Balances, Reports, Audit Log) — there is nothing extra to give this person.</p>
                    @else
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
                        <div class="flex items-center gap-4">
                            <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Save Extra Rights</button>
                        </div>
                    </form>
                    @endif
                </div>
                @endif

            </div>
        </div>
    </div>
</x-app-layout>
