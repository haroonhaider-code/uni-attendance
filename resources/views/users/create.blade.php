<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Add Login
        </h1>
        <p class="mt-1 text-sm text-slate-600">Create a login account and optionally link it to an employee.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4" role="alert">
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
                        <input type="text" id="name" name="name" value="{{ old('name') }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                        <x-input-error id="name-error" :messages="$errors->get('name')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">Email *</label>
                        <input type="email" id="email" name="email" value="{{ old('email') }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                        <x-input-error id="email-error" :messages="$errors->get('email')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-medium text-slate-700">Password *</label>
                        <input type="password" id="password" name="password" required autocomplete="new-password" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                        <x-input-error id="password-error" :messages="$errors->get('password')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Minimum 12 characters, with letters and numbers.</p>
                        <x-password-checklist input="password" />
                        <p class="mt-1 text-xs text-slate-600">Share it with the person once, privately - never in a group chat.</p>
                    </div>

                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Confirm Password *</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" required autocomplete="new-password" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('password_confirmation') aria-invalid="true" aria-describedby="password_confirmation-error" @enderror>
                        <x-input-error id="password_confirmation-error" :messages="$errors->get('password_confirmation')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Minimum 12 characters, with letters and numbers.</p>
                    </div>

                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Link to Employee</label>
                        <select id="employee_id" name="employee_id" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('employee_id') aria-invalid="true" aria-describedby="employee_id-error" @enderror>
                            <option value="">-- No link (login only) --</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id', $selectedEmployeeId ?? null) == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }}) - {{ ['employee' => 'Employee', 'hr' => 'HR', 'it' => 'IT', 'department_manager' => 'Department Head', 'admin' => 'Admin', 'super_admin' => 'Super Admin'][$e->role] ?? $e->role }}</option>
                            @endforeach
                        </select>
                        <x-input-error id="employee_id-error" :messages="$errors->get('employee_id')" class="mt-1 w-full" />
                        {{-- Linking: login ko employee record se joro to uski apni attendance/leaves dikhti hain - aur wohi email use karo jo employee record par hai, warna My Record nahi khulega. Admin/super_admin standalone hain, unko link nahi karte. --}}
                        <p class="mt-1 text-xs text-slate-600">Links this login to the staff record. Use the same email as the employee record. <span class="font-semibold text-slate-800">Admin and super_admin logins are standalone - leave this empty for them.</span></p>
                    </div>

                    {{-- Standalone admin (Haroon, 2026-12-06): choosing
                         admin / super_admin clears and locks the link
                         select - the server rejects a link anyway. --}}
                    <script nonce="{{ $cspNonce ?? '' }}">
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
                        <select id="role" name="role" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('role') aria-invalid="true" aria-describedby="role-error" @enderror>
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
                        <x-input-error id="role-error" :messages="$errors->get('role')" class="mt-1 w-full" />
                        @if(! auth()->user()->isSuperAdmin())
                        <p class="mt-1 text-xs text-slate-600">Only a super_admin can create a department_manager, admin or super_admin login.</p>
                        @endif
                        {{-- Two-step approval (2026-12-04, P1-2): a Department Head
                             must be linked to an employee who belongs to a department
                             (Link to Employee above) - without a link and a department
                             the account sees nothing and cannot approve, and the form
                             refuses to save it. --}}
                        <p class="mt-1 text-xs text-slate-600">Department Head needs a linked employee in a department, or the account sees nothing.</p>
                    </div>

                    <div class="flex gap-3">
                        <x-primary-button>Create Login</x-primary-button>
                        <a href="{{ route('users.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
