<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Add Login
        </h2>
        <p class="mt-1 text-sm text-slate-600">Create a login account and optionally link it to an employee.</p>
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

                <form method="POST" action="{{ route('users.store') }}" class="space-y-4">
                    @csrf
                    <p class="text-xs text-slate-600">* Required</p>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name *</label>
                        <input type="text" id="name" name="name" value="{{ old('name') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">Email *</label>
                        <input type="email" id="email" name="email" value="{{ old('email') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-medium text-slate-700">Password *</label>
                        <input type="password" id="password" name="password" required autocomplete="new-password" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">Minimum 12 characters, with letters and numbers.</p>
                        <x-password-checklist input="password" />
                        <p class="mt-1 text-xs text-slate-600">Share it with the person once, privately - never in a group chat.</p>
                    </div>

                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Confirm Password *</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" required autocomplete="new-password" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">Minimum 12 characters, with letters and numbers.</p>
                    </div>

                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Link to Employee</label>
                        <select id="employee_id" name="employee_id" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            <option value="">-- No link (login only) --</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id', $selectedEmployeeId ?? null) == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }}) - {{ ['employee' => 'Employee', 'hr' => 'HR', 'it' => 'IT', 'department_manager' => 'Department Head', 'admin' => 'Admin', 'super_admin' => 'Super Admin'][$e->role] ?? $e->role }}</option>
                            @endforeach
                        </select>
                        {{-- Linking: login ko employee record se joro to uski apni attendance/leaves dikhti hain - aur wohi email use karo jo employee record par hai, warna My Record nahi khulega. Admin/super_admin standalone hain, unko link nahi karte. --}}
                        <p class="mt-1 text-xs text-slate-600">Linking connects this login to the staff record (own attendance, own leaves). The login role and the employee role are kept in step. Use the same email address as the employee record so their My Record works. <span class="font-semibold text-slate-800">Admin and super_admin logins are standalone - leave this empty for them.</span></p>
                    </div>

                    {{-- Standalone admin (Haroon, 2026-12-06): choosing
                         admin / super_admin clears and locks the link
                         select - the server rejects a link anyway. --}}
                    <script>
                        (function () {
                            var role = document.getElementById('role');
                            var link = document.getElementById('employee_id');
                            function syncLink() {
                                var standalone = role.value === 'admin' || role.value === 'super_admin';
                                link.disabled = standalone;
                                if (standalone) link.value = '';
                            }
                            role.addEventListener('change', syncLink);
                            syncLink();
                        })();
                    </script>

                    <div>
                        <label for="role" class="block text-sm font-medium text-slate-700">Role *</label>
                        <select id="role" name="role" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            <option value="employee" {{ old('role', 'employee') == 'employee' ? 'selected' : '' }}>Employee</option>
                            <option value="hr" {{ old('role') == 'hr' ? 'selected' : '' }}>HR</option>
                            <option value="it" {{ old('role') == 'it' ? 'selected' : '' }}>IT</option>
                            {{-- Round 6 (Panel Round 5 note): department_manager is
                                 super_admin-only to assign, like admin - a plain
                                 admin used to see it and only got a server error. --}}
                            @if(auth()->user()->isSuperAdmin())
                            <option value="department_manager" {{ old('role') == 'department_manager' ? 'selected' : '' }}>Department Head</option>
                            <option value="admin" {{ old('role') == 'admin' ? 'selected' : '' }}>Admin</option>
                            <option value="super_admin" {{ old('role') == 'super_admin' ? 'selected' : '' }}>Super Admin</option>
                            @endif
                        </select>
                        @if(! auth()->user()->isSuperAdmin())
                        <p class="mt-1 text-xs text-slate-600">Only a super_admin can create a department_manager, admin or super_admin login.</p>
                        @endif
                        {{-- Two-step approval (2026-12-04, P1-2): a Department Head
                             must be linked to an employee who belongs to a department
                             (Link to Employee above) - without a link and a department
                             the account sees nothing and cannot approve, and the form
                             refuses to save it. --}}
                        <p class="mt-1 text-xs text-slate-600">Department Head (department_manager): needs a linked employee in a department - without one the account sees nothing and cannot approve.</p>
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Create Login</button>
                        <a href="{{ route('users.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 self-center">Cancel</a>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
