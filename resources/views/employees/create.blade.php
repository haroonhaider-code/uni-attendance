<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            Add Employee
        </h1>
        <p class="mt-1 text-sm text-slate-600">Add a new staff record - details, department, shift and role.</p>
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

                <form method="POST" action="{{ route('employees.store') }}" enctype="multipart/form-data" class="space-y-5">
                    <p class="text-xs text-slate-600">* Required</p>
                    <h3 class="text-lg font-semibold text-slate-900">Employee Details</h3>
                    @csrf

                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee ID *</label>
                        <input type="text" id="employee_id" name="employee_id" value="{{ old('employee_id') }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('employee_id') aria-invalid="true" aria-describedby="employee_id-error" @enderror>
                        <x-input-error id="employee_id-error" :messages="$errors->get('employee_id')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Numeric ID from the biometric machine enrolment, e.g. 7044. Must be unique.</p>
                    </div>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name *</label>
                        <input type="text" id="name" name="name" value="{{ old('name') }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                        <x-input-error id="name-error" :messages="$errors->get('name')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="designation" class="block text-sm font-medium text-slate-700">Designation</label>
                        <input type="text" id="designation" name="designation" value="{{ old('designation') }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('designation') aria-invalid="true" aria-describedby="designation-error" @enderror>
                        <x-input-error id="designation-error" :messages="$errors->get('designation')" class="mt-1 w-full" />
                    </div>

                    {{-- ALMS Information card fields (Haroon, 2026-12-04):
                         create is admin-only already. --}}
                    <div>
                        <label for="specialization" class="block text-sm font-medium text-slate-700">Specialization</label>
                        <input type="text" id="specialization" name="specialization" value="{{ old('specialization') }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('specialization') aria-invalid="true" aria-describedby="specialization-error" @enderror>
                        <x-input-error id="specialization-error" :messages="$errors->get('specialization')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">e.g. the subject taught.</p>
                    </div>

                    <div>
                        <label for="date_of_birth" class="block text-sm font-medium text-slate-700">Date of Birth</label>
                        <input type="date" id="date_of_birth" name="date_of_birth" value="{{ old('date_of_birth') }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('date_of_birth') aria-invalid="true" aria-describedby="date_of_birth-error" @enderror>
                        <x-input-error id="date_of_birth-error" :messages="$errors->get('date_of_birth')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Date of birth as on the employee's record.</p>
                    </div>

                    <div>
                        <label for="category" class="block text-sm font-medium text-slate-700">Category</label>
                        <select id="category" name="category" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('category') aria-invalid="true" aria-describedby="category-error" @enderror>
                            <option value="">-- Select --</option>
                            <option value="Faculty" {{ old('category') == 'Faculty' ? 'selected' : '' }}>Faculty</option>
                            <option value="Staff" {{ old('category') == 'Staff' ? 'selected' : '' }}>Staff</option>
                        </select>
                        <x-input-error id="category-error" :messages="$errors->get('category')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Faculty = teaching staff, Staff = non-teaching.</p>
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
                        <input type="email" id="email" name="email" value="{{ old('email') }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                        <x-input-error id="email-error" :messages="$errors->get('email')" class="mt-1 w-full" />
                    </div>

                    <h3 class="border-t border-slate-200 pt-5 text-lg font-semibold text-slate-900">Department, Shift and Role</h3>
                    <div>
                        <label for="department_id" class="block text-sm font-medium text-slate-700">Department</label>
                        <select id="department_id" name="department_id" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('department_id') aria-invalid="true" aria-describedby="department_id-error" @enderror>
                            <option value="">-- Select --</option>
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}" {{ old('department_id', $selectedDepartmentId ?? '') == $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error id="department_id-error" :messages="$errors->get('department_id')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="shift_id" class="block text-sm font-medium text-slate-700">Shift</label>
                        <select id="shift_id" name="shift_id" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('shift_id') aria-invalid="true" aria-describedby="shift_id-error" @enderror>
                            <option value="">-- Select --</option>
                            @foreach ($shifts as $s)
                                <option value="{{ $s->id }}" {{ old('shift_id') == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                            @endforeach
                        </select>
                        <x-input-error id="shift_id-error" :messages="$errors->get('shift_id')" class="mt-1 w-full" />
                    </div>

                    {{-- Weekly off days override (2026-12-05): Default =
                         shift ke off days; Custom = is employee ke apne
                         alag off days; No weekly off = 7 din kaam.
                         Sirf weekly-pattern shift par lagta hai, rotating shift is override ko ignore karti hai. --}}
                    <div class="border-t border-slate-200 pt-4">
                        <h3 class="text-lg font-semibold text-slate-900">Weekly Off Days</h3>
                        <label for="off_days_mode" class="mt-2 block text-sm font-medium text-slate-700">Weekly Off Days (override)</label>
                        <select id="off_days_mode" name="off_days_mode" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('off_days_mode') aria-invalid="true" aria-describedby="off_days_mode-error" @enderror>
                            <option value="default" {{ old('off_days_mode', 'default') == 'default' ? 'selected' : '' }}>Default (shift's off days)</option>
                            <option value="custom" {{ old('off_days_mode') == 'custom' ? 'selected' : '' }}>Custom days (choose below)</option>
                            <option value="none" {{ old('off_days_mode') == 'none' ? 'selected' : '' }}>No weekly off (7 days working)</option>
                        </select>
                        <x-input-error id="off_days_mode-error" :messages="$errors->get('off_days_mode')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Default: shift's off days. Custom: this employee's off days. Weekly-pattern shifts only.</p>
                        <div id="off-days-checkboxes" class="mt-2 flex flex-wrap gap-3">
                            @foreach([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $dayNum => $dayName)
                            <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                                <input type="checkbox" name="off_days[]" value="{{ $dayNum }}" {{ in_array($dayNum, array_map('intval', (array) old('off_days', []))) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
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

                    <div>
                        <label for="campus" class="block text-sm font-medium text-slate-700">Campus</label>
                        <input type="text" id="campus" name="campus" value="{{ old('campus', 'CFD Campus') }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('campus') aria-invalid="true" aria-describedby="campus-error" @enderror>
                        <x-input-error id="campus-error" :messages="$errors->get('campus')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="joining_date" class="block text-sm font-medium text-slate-700">Joining Date</label>
                        <input type="date" id="joining_date" name="joining_date" value="{{ old('joining_date') }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('joining_date') aria-invalid="true" aria-describedby="joining_date-error" @enderror>
                        <x-input-error id="joining_date-error" :messages="$errors->get('joining_date')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Pro-rata leave entitlement for the joining year.</p>
                    </div>

                    {{-- HR kabhi Role nahi badalti (Haroon, 2026-12-08): Role select
                         sirf admin ko dikhta hai; HR ki form mein hidden employee
                         value jati hai, aur store() bhi non-admin ki role force
                         karta hai, taake crafted request se bhi hr / it na ban sake. --}}
                    @can('manage-employees')
                    <div>
                        <label for="role" class="block text-sm font-medium text-slate-700">Role *</label>
                        <select id="role" name="role" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('role') aria-invalid="true" aria-describedby="role-error" @enderror>
                            <option value="employee" {{ old('role', 'employee') == 'employee' ? 'selected' : '' }}>Employee</option>
                            <option value="hr" {{ old('role') == 'hr' ? 'selected' : '' }}>HR</option>
                            <option value="it" {{ old('role') == 'it' ? 'selected' : '' }}>IT</option>
                            {{-- Round 6 (Panel Round 5 note): admin / super_admin /
                                 department_manager are super_admin-only to assign
                                 (server enforces it) - a plain admin used to see
                                 them and only got an error on submit.
                                 Standalone admin (Haroon, 2026-12-06): admin /
                                 super_admin are NEVER set here - admin logins
                                 are standalone accounts made on the Users page. --}}
                            @if(auth()->user()->isSuperAdmin())
                            <option value="department_manager" {{ old('role') == 'department_manager' ? 'selected' : '' }}>Department Head</option>
                            @endif
                        </select>
                        <x-input-error id="role-error" :messages="$errors->get('role')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">The role decides what this person can see and do in the system.</p>
                        @if(! auth()->user()->isSuperAdmin())
                        <p class="mt-1 text-xs text-slate-600">Only a super_admin can assign department_manager. Admin logins are created on the Users page.</p>
                        @else
                        <p class="mt-1 text-xs text-slate-600">Admin and super_admin logins are standalone accounts - create them on the Users page, never here.</p>
                        @endif
                        {{-- Two-step approval (2026-12-04, P1-2): a Department Head
                             needs a Department above - without one the manager sees
                             nothing and cannot approve, and the form refuses to
                             save it. --}}
                        <p class="mt-1 text-xs text-slate-600">Department Head needs a department, or they see nothing and cannot approve.</p>
                    </div>
                    @else
                    <input type="hidden" name="role" value="employee">
                    @endcan

                    <h3 class="border-t border-slate-200 pt-5 text-lg font-semibold text-slate-900">Status and Photo</h3>
                    {{-- HR full responsibilities (Haroon, 2026-12-07):
                         HR never sets Status - a record HR creates is
                         always Active (store() forces it), so the
                         checkbox is admin-only here. --}}
                    @can('manage-employees')
                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', true) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Active</span>
                        </label>
                        <p class="mt-1 text-xs text-slate-600">Inactive staff cannot punch in and are hidden from the active lists.</p>
                    </div>
                    @endcan

                    {{-- Biometric consent (Haroon, 2026-12-06 - E1):
                         fingerprint attendance ki razamandi. --}}
                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="biometric_consent" value="0">
                            <input type="checkbox" name="biometric_consent" value="1" {{ old('biometric_consent', false) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Biometric consent given</span>
                        </label>
                    </div>

                    {{-- Per-employee auto check-out (Haroon, 2026-12-06):
                         if ticked, the system checks the employee out
                         automatically at shift end; if unticked, it does
                         not - the employee must punch Out themselves. --}}
                    <div>
                        <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                            <input type="hidden" name="auto_checkout_enabled" value="0">
                            <input type="checkbox" id="auto_checkout_enabled" name="auto_checkout_enabled" value="1" {{ old('auto_checkout_enabled', true) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                            <span class="ml-2 text-sm text-slate-700">Auto check-out</span>
                        </label>
                        <p class="mt-1 text-xs text-slate-600">Checks out automatically at shift end. Untick on event days to keep overtime.</p>
                    </div>

                    <div>
                        <label for="photo" class="block text-sm font-medium text-slate-700">Profile Photo</label>
                        <input type="file" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="mt-1 block w-full text-sm text-slate-600 file:mr-4 file:rounded-lg file:border-0 file:bg-sky-700 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-white hover:file:bg-sky-800" @error('photo') aria-invalid="true" aria-describedby="photo-error" @enderror>
                        <x-input-error id="photo-error" :messages="$errors->get('photo')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Optional. JPG, PNG or WebP, max 2 MB. A plain profile picture only - not a fingerprint.</p>
                    </div>

                    <div class="flex gap-3">
                        <x-primary-button>Save Employee</x-primary-button>
                        <a href="{{ route('employees.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                    </div>
                    <p class="text-xs text-slate-600">Next: create this person's login from Users &rarr; Add Login.</p>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
