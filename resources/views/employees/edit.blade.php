<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            Edit Employee - {{ $employee->name }}
        </h1>
        <p class="mt-1 text-sm text-slate-600">Update this employee's details, assignment and role.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-xl p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4" role="alert">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('employees.update', $employee) }}" enctype="multipart/form-data" class="space-y-5">
                    <p class="text-xs text-slate-600">* Required</p>
                    <h3 class="text-lg font-semibold text-slate-900">Employee Details</h3>
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee ID *</label>
                        <input id="employee_id" type="text" name="employee_id" value="{{ old('employee_id', $employee->employee_id) }}" required @cannot('edit-employee-data') readonly @endcannot class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm {{ auth()->user()->can('edit-employee-data') ? '' : 'bg-slate-100 text-slate-500' }} min-h-11" @error('employee_id') aria-invalid="true" aria-describedby="employee_id-error" @enderror>
                        <x-input-error id="employee_id-error" :messages="$errors->get('employee_id')" class="mt-1 w-full" />
                        @cannot('edit-employee-data')
                        <p class="mt-1 text-xs text-slate-600">Only Admin or HR can change the Employee ID.</p>
                        @endcannot
                    </div>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $employee->name) }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                        <x-input-error id="name-error" :messages="$errors->get('name')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="designation" class="block text-sm font-medium text-slate-700">Designation</label>
                        <input id="designation" type="text" name="designation" value="{{ old('designation', $employee->designation) }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('designation') aria-invalid="true" aria-describedby="designation-error" @enderror>
                        <x-input-error id="designation-error" :messages="$errors->get('designation')" class="mt-1 w-full" />
                    </div>

                    {{-- ALMS Information card fields (Haroon, 2026-12-04):
                         admin-only - a plain Employee never sees or sets
                         Specialization / Date of Birth / Category. --}}
                    @can('edit-employee-data')
                    <div>
                        <label for="specialization" class="block text-sm font-medium text-slate-700">Specialization</label>
                        <input id="specialization" type="text" name="specialization" value="{{ old('specialization', $employee->specialization) }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('specialization') aria-invalid="true" aria-describedby="specialization-error" @enderror>
                        <x-input-error id="specialization-error" :messages="$errors->get('specialization')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="date_of_birth" class="block text-sm font-medium text-slate-700">Date of Birth</label>
                        <input id="date_of_birth" type="date" name="date_of_birth" value="{{ old('date_of_birth', $employee->date_of_birth ? $employee->date_of_birth->format('Y-m-d') : '') }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('date_of_birth') aria-invalid="true" aria-describedby="date_of_birth-error" @enderror>
                        <x-input-error id="date_of_birth-error" :messages="$errors->get('date_of_birth')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="category" class="block text-sm font-medium text-slate-700">Category</label>
                        <select id="category" name="category" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('category') aria-invalid="true" aria-describedby="category-error" @enderror>
                            <option value="">-- Select --</option>
                            <option value="Faculty" {{ old('category', $employee->category) == 'Faculty' ? 'selected' : '' }}>Faculty</option>
                            <option value="Staff" {{ old('category', $employee->category) == 'Staff' ? 'selected' : '' }}>Staff</option>
                        </select>
                        <x-input-error id="category-error" :messages="$errors->get('category')" class="mt-1 w-full" />
                    </div>
                    @endcan

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $employee->email) }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                        <x-input-error id="email-error" :messages="$errors->get('email')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="photo" class="block text-sm font-medium text-slate-700">Profile Photo</label>
                        <div class="mt-2 flex items-center gap-4">
                            <x-profile-photo :photo="$employee->photoUrl()" :name="$employee->name" size="h-16 w-16" />
                            <div class="flex-1">
                                <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="block w-full text-sm text-slate-600 file:mr-4 file:rounded-lg file:border-0 file:bg-sky-700 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-white hover:file:bg-sky-800" @error('photo') aria-invalid="true" aria-describedby="photo-error" @enderror>
                                <x-input-error id="photo-error" :messages="$errors->get('photo')" class="mt-1 w-full" />
                                <p class="mt-1 text-xs text-slate-600">JPG, PNG or WebP, max 2 MB. A plain profile picture only, not a fingerprint.</p>
                            </div>
                        </div>
                        @if($employee->photoUrl())
                        <label class="mt-2 inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="checkbox" name="remove_photo" value="1" class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Remove current photo</span>
                        </label>
                        @endif
                    </div>

                    @can('edit-employee-data')
                    <h3 class="border-t border-slate-200 pt-5 text-lg font-semibold text-slate-900">Department and Shift</h3>
                    <div>
                        <label for="department_id" class="block text-sm font-medium text-slate-700">Department</label>
                        <select id="department_id" name="department_id" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('department_id') aria-invalid="true" aria-describedby="department_id-error" @enderror>
                            <option value="">-- Select --</option>
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}" {{ old('department_id', $employee->department_id) == $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error id="department_id-error" :messages="$errors->get('department_id')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="shift_id" class="block text-sm font-medium text-slate-700">Shift</label>
                        <select id="shift_id" name="shift_id" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('shift_id') aria-invalid="true" aria-describedby="shift_id-error" @enderror>
                            <option value="">-- Select --</option>
                            @foreach ($shifts as $s)
                                <option value="{{ $s->id }}" {{ old('shift_id', $employee->shift_id) == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error id="shift_id-error" :messages="$errors->get('shift_id')" class="mt-1 w-full" />
                    </div>

                    {{-- Weekly off days override (2026-12-05): Default =
                         shift ke off days; Custom = is employee ke apne
                         alag off days; No weekly off = 7 din kaam.
                         Sirf weekly-pattern shift par lagta hai, rotating shift is override ko ignore karti hai. --}}
                    @php
                        $empOffDaysMode = old('off_days_mode', $employee->off_days === null ? 'default' : (count($employee->off_days) === 0 ? 'none' : 'custom'));
                        $savedEmpOffDays = is_array($employee->off_days) ? array_map('intval', $employee->off_days) : [];
                    @endphp
                    <div class="border-t border-slate-200 pt-4">
                        <h3 class="text-lg font-semibold text-slate-900">Weekly Off Days</h3>
                        <label for="off_days_mode" class="mt-2 block text-sm font-medium text-slate-700">Weekly Off Days (override)</label>
                        <select id="off_days_mode" name="off_days_mode" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('off_days_mode') aria-invalid="true" aria-describedby="off_days_mode-error" @enderror>
                            <option value="default" {{ $empOffDaysMode == 'default' ? 'selected' : '' }}>Default (shift's off days)</option>
                            <option value="custom" {{ $empOffDaysMode == 'custom' ? 'selected' : '' }}>Custom days (choose below)</option>
                            <option value="none" {{ $empOffDaysMode == 'none' ? 'selected' : '' }}>No weekly off (7 days working)</option>
                        </select>
                        <x-input-error id="off_days_mode-error" :messages="$errors->get('off_days_mode')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Default: shift's off days. Custom: this employee's off days. Weekly-pattern shifts only.</p>
                        <div id="off-days-checkboxes" class="mt-2 flex flex-wrap gap-3">
                            @foreach([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $dayNum => $dayName)
                            <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                                <input type="checkbox" name="off_days[]" value="{{ $dayNum }}" {{ in_array($dayNum, array_map('intval', (array) old('off_days', $savedEmpOffDays))) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                                <span class="ml-1 text-sm text-slate-700">{{ $dayName }}</span>
                            </label>
                            @endforeach
                        </div>
                    </div>
                    {{-- Sirf "Custom" par din chune ja sakte hain, Default/None par checkboxes band rehte hain, taake ghalat off days save na hon. --}}
                    <script nonce="{{ $cspNonce ?? '' }}">
                        (function () {
                            var mode = document.getElementById('off_days_mode');
                            var wrap = document.getElementById('off-days-checkboxes');
                            function sync() {
                                var custom = mode.value === 'custom';
                                wrap.querySelectorAll('input[type="checkbox"]').forEach(function (box) { box.disabled = !custom; });
                                wrap.classList.toggle('opacity-50', !custom);
                            }
                            mode.addEventListener('change', sync);
                            sync();
                        })();
                    </script>
                    @endcan

                    {{-- Per-employee auto check-out (Haroon, 2026-12-06):
                         if ticked, the system checks the employee out
                         automatically at shift end; if unticked, it does
                         not - the employee must punch Out themselves.
                         Your own toggle cannot be changed here - My
                         Record is read-only, and the server also forces
                         the stored value. --}}
                    @if((int) auth()->user()->employee_id !== (int) $employee->id)
                    <div class="border-t border-slate-200 pt-4">
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="auto_checkout_enabled" value="0">
                            <input type="checkbox" id="auto_checkout_enabled" name="auto_checkout_enabled" value="1" {{ old('auto_checkout_enabled', $employee->wantsAutoCheckout()) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Auto check-out</span>
                        </label>
                        <p class="mt-1 text-xs text-slate-600">Checks out automatically at shift end. Untick on event days to keep overtime.</p>
                    </div>
                    @else
                    <div class="border-t border-slate-200 pt-4">
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="checkbox" id="auto_checkout_enabled" value="1" {{ $employee->wantsAutoCheckout() ? 'checked' : '' }} disabled class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600 disabled:opacity-50">
                            <span class="ml-2 text-sm text-slate-500">Auto check-out</span>
                        </label>
                        <p class="mt-1 text-xs text-slate-600">Your own auto check-out is set by an admin.</p>
                    </div>
                    @endif

                    <div>
                        <label for="campus" class="block text-sm font-medium text-slate-700">Campus</label>
                        <input id="campus" type="text" name="campus" value="{{ old('campus', $employee->campus) }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('campus') aria-invalid="true" aria-describedby="campus-error" @enderror>
                        <x-input-error id="campus-error" :messages="$errors->get('campus')" class="mt-1 w-full" />
                    </div>

                    @can('edit-employee-data')
                    <div>
                        <label for="joining_date" class="block text-sm font-medium text-slate-700">Joining Date</label>
                        <input id="joining_date" type="date" name="joining_date" value="{{ old('joining_date', $employee->joining_date ? $employee->joining_date->format('Y-m-d') : '') }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('joining_date') aria-invalid="true" aria-describedby="joining_date-error" @enderror>
                        <x-input-error id="joining_date-error" :messages="$errors->get('joining_date')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Sets the pro-rata leave entitlement for the joining year.</p>
                    </div>
                    @endcan

                    @can('manage-employees')
                    <h3 class="border-t border-slate-200 pt-5 text-lg font-semibold text-slate-900">Role and Status</h3>
                    <div>
                        <label for="role" class="block text-sm font-medium text-slate-700">Role *</label>
                        <select id="role" name="role" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('role') aria-invalid="true" aria-describedby="role-error" @enderror>
                            <option value="employee" {{ old('role', $employee->role) == 'employee' ? 'selected' : '' }}>Employee</option>
                            <option value="hr" {{ old('role', $employee->role) == 'hr' ? 'selected' : '' }}>HR</option>
                            <option value="it" {{ old('role', $employee->role) == 'it' ? 'selected' : '' }}>IT</option>
                            {{-- Round 6 (Panel Round 5 note): privileged roles are
                                 super_admin-only to assign - hidden from a plain
                                 admin. When the record ALREADY holds a privileged
                                 role, a plain admin still sees it (disabled) and
                                 the hidden input submits it back unchanged, so
                                 the required role field still validates and the
                                 server's same-value guard passes.
                                 Standalone admin (Haroon, 2026-12-06): admin /
                                 super_admin are NEVER set here, not even by a
                                 super_admin - a record that already holds one
                                 (Haroon's 7044) shows it disabled and submits
                                 it back unchanged, so the record stays as-is. --}}
                            @if(auth()->user()->isSuperAdmin())
                            <option value="department_manager" {{ old('role', $employee->role) == 'department_manager' ? 'selected' : '' }}>Department Head</option>
                            @if(in_array($employee->role, ['admin', 'super_admin'], true))
                            <option value="{{ $employee->role }}" selected disabled>{{ ['admin' => 'Admin', 'super_admin' => 'Super Admin'][$employee->role] ?? $employee->role }} (standalone admin account - change it on the Users page)</option>
                            @endif
                            @elseif(in_array($employee->role, ['department_manager', 'admin', 'super_admin'], true))
                            <option value="{{ $employee->role }}" selected disabled>{{ ['department_manager' => 'Department Head', 'admin' => 'Admin', 'super_admin' => 'Super Admin'][$employee->role] ?? $employee->role }} (only a super_admin can change this role)</option>
                            @endif
                        </select>
                        <x-input-error id="role-error" :messages="$errors->get('role')" class="mt-1 w-full" />
                        @if(in_array($employee->role, ['admin', 'super_admin'], true) || (! auth()->user()->isSuperAdmin() && $employee->role === 'department_manager'))
                        <input type="hidden" name="role" value="{{ $employee->role }}">
                        @endif
                        @if($employee->user && $employee->user->role !== $employee->role)
                        <div class="mt-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            This person signs in as {{ ['employee' => 'Employee', 'hr' => 'HR', 'it' => 'IT', 'department_manager' => 'Department Head', 'admin' => 'Admin', 'super_admin' => 'Super Admin'][$employee->user->role] ?? $employee->user->role }}. Saving a lower role here will also lower their login - only a super_admin can lower an admin role held on the login account.
                        </div>
                        @endif
                        {{-- Two-step approval (2026-12-04, P1-2): a Department Head
                             needs a department - without one the manager sees
                             nothing and cannot approve, and the form refuses to
                             save it. --}}
                        <p class="mt-1 text-xs text-slate-600">Department Head (department_manager): needs a department.</p>
                        @if($employee->role === 'department_manager' && ! $employee->department_id)
                        <div class="mt-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            Warning: this Department Head has no department - the account currently sees nothing and cannot approve. Set a department before saving.
                        </div>
                        @endif
                    </div>

                    <div id="current-password-field">
                        <label for="current_password" class="block text-sm font-medium text-slate-700">Your current password</label>
                        <input type="password" id="current_password" name="current_password" autocomplete="current-password" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('current_password') aria-invalid="true" aria-describedby="current_password-error" @enderror>
                        <x-input-error id="current_password-error" :messages="$errors->get('current_password')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Required when you demote an admin/super_admin - a step-up check so a stolen session cannot do it.</p>
                    </div>
                    <script nonce="{{ $cspNonce ?? '' }}">
                        (function () {
                            var role = document.getElementById('role');
                            var field = document.getElementById('current-password-field');
                            var original = @json($employee->role);
                            var rank = { employee: 0, hr: 0, it: 0, department_manager: 0, admin: 1, super_admin: 2 };
                            function sync() {
                                var demotion = (rank[original] ?? 0) > 0 && (rank[role.value] ?? 0) < (rank[original] ?? 0);
                                field.classList.toggle('hidden', !demotion);
                            }
                            role.addEventListener('change', sync);
                            sync();
                        })();
                    </script>

                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $employee->is_active) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Active</span>
                        </label>
                    </div>
                    @endcan

                    {{-- Biometric consent (Haroon, 2026-12-06 - E1):
                         fingerprint istemal karne ki razamandi. Sirf
                         Admin / HR dekh sakte hain - IT / DM ko yeh
                         field nahi dikhta (server bhi force-back karta
                         hai). Consent ke baghair ADMS punch accept
                         nahi karta. --}}
                    @if(auth()->user()->isAdmin() || auth()->user()->isHr())
                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="biometric_consent" value="0">
                            <input type="checkbox" name="biometric_consent" value="1" {{ old('biometric_consent', $employee->biometric_consent) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Biometric consent given</span>
                        </label>
                        @if($employee->biometric_consent_at)
                        <p class="mt-1 text-xs text-slate-600">Consent given: {{ $employee->biometric_consent_at->format('d M Y, h:i A') }}</p>
                        @endif
                    </div>
                    @endif

                    <div class="flex gap-3">
                        <x-primary-button>Update Employee</x-primary-button>
                        @can('manage-employee-records')
                        <a href="{{ route('employees.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                        @else
                        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                        @endcan
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
