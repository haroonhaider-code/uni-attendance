<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-900 leading-tight">
            Edit Employee — {{ $employee->name }}
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-xl p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded mb-4">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('employees.update', $employee) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee ID *</label>
                        <input id="employee_id" type="text" name="employee_id" value="{{ old('employee_id', $employee->employee_id) }}" required @cannot('manage-employees') readonly @endcannot class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $employee->name) }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="designation" class="block text-sm font-medium text-slate-700">Designation</label>
                        <input id="designation" type="text" name="designation" value="{{ old('designation', $employee->designation) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $employee->email) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    @can('manage-employees')
                    <div>
                        <label for="department_id" class="block text-sm font-medium text-slate-700">Department</label>
                        <select id="department_id" name="department_id" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="">-- Select --</option>
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}" {{ old('department_id', $employee->department_id) == $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="shift_id" class="block text-sm font-medium text-slate-700">Shift</label>
                        <select id="shift_id" name="shift_id" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="">-- Select --</option>
                            @foreach ($shifts as $s)
                                <option value="{{ $s->id }}" {{ old('shift_id', $employee->shift_id) == $s->id ? 'selected' : '' }}>{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endcan

                    <div>
                        <label for="campus" class="block text-sm font-medium text-slate-700">Campus</label>
                        <input id="campus" type="text" name="campus" value="{{ old('campus', $employee->campus) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    @can('manage-employees')
                    <div>
                        <label for="role" class="block text-sm font-medium text-slate-700">Role</label>
                        <select id="role" name="role" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="employee" {{ old('role', $employee->role) == 'employee' ? 'selected' : '' }}>employee</option>
                            <option value="admin" {{ old('role', $employee->role) == 'admin' ? 'selected' : '' }}>admin</option>
                            {{-- super_admin option sirf super_admin ko dikhta hai;
                                 plain admin is value ko submit bhi kare to
                                 controller 403 dega (Panel Round 3). --}}
                            @if(auth()->user()->isSuperAdmin())
                            <option value="super_admin" {{ old('role', $employee->role) == 'super_admin' ? 'selected' : '' }}>super_admin</option>
                            @endif
                        </select>
                        <p class="mt-1 text-xs text-slate-600">Role sirf super_admin badal sakta hai. Apni khud ki role super_admin se/to nahi badli ja sakti, aur aakhri super_admin ki role nahi badli ja sakti.</p>
                    </div>

                    <div>
                        <label class="inline-flex items-center">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $employee->is_active) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm text-slate-700">Active</span>
                        </label>
                    </div>
                    @endcan

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-600 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Update Employee</button>
                        @can('manage-employees')
                        <a href="{{ route('employees.index') }}" class="text-sm text-slate-600 underline self-center">Cancel</a>
                        @else
                        <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline self-center">Cancel</a>
                        @endcan
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
