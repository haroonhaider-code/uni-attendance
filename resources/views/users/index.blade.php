<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Users (Login Accounts)
        </h1>
        <p class="mt-1 text-sm text-slate-600">Login accounts - each login can be linked to an employee record.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-3 py-3 sm:px-4 rounded-xl" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                    <form method="GET" action="{{ route('users.index') }}" class="flex flex-wrap gap-2">
                        <label for="search" class="sr-only">Search users by name or email</label>
                        <input id="search" type="text" name="search" value="{{ $search }}" placeholder="Search by name or email..." aria-label="Search users by name or email" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm w-full sm:w-64 min-h-11">
                        {{-- C19: role filter - same labels as the Role column. --}}
                        <label for="role" class="sr-only">Filter by role</label>
                        <select id="role" name="role" aria-label="Filter by role" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11">
                            <option value="">All roles</option>
                            @foreach (['employee' => 'Employee', 'hr' => 'HR', 'it' => 'IT', 'department_manager' => 'Department Head', 'admin' => 'Admin', 'super_admin' => 'Super Admin'] as $value => $label)
                                <option value="{{ $value }}" {{ ($role ?? '') === $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-primary-button>Filter</x-primary-button>
                        @if ($search || ($role ?? null))
                            <a href="{{ route('users.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                        @endif
                    </form>
                    {{-- Round 3 (Team 3 P2): Add/Edit/Delete are manage
                         actions - the list itself is admin-only via the
                         manage-employees gate (UserController::index), and
                         the buttons are hidden from anyone without it
                         instead of showing controls that only 403. --}}
                    @can('manage-employees')
                    <a href="{{ route('users.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">+ Add Login</a>
                    @endcan
                </div>

                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                <table class="min-w-full max-md:table-fixed max-md:[&_td]:[overflow-wrap:anywhere] max-md:[&_td_.rounded-full]:[overflow-wrap:normal] divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="max-md:w-[40%] px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Name</th>
                            <th scope="col" class="hidden md:table-cell px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Email</th>
                            <th scope="col" class="hidden md:table-cell px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Linked Employee</th>
                            <th scope="col" class="max-md:w-[25%] px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Role</th>
                            <th scope="col" class="px-3 py-3 sm:px-4 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($users as $u)
                            <tr class="transition hover:bg-sky-50/50">
                                <td class="px-3 py-4 sm:px-4 font-semibold text-slate-900">{{ $u->name }}
                                    <span class="mt-1 block break-all text-xs font-normal text-slate-600 md:hidden">{{ $u->email }}</span>

                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $u->employee ? $u->employee->name . ' (' . $u->employee->employee_id . ')' : 'Not linked' }}</span>
                                </td>
                                <td class="hidden md:table-cell px-3 py-4 sm:px-4 text-slate-600">{{ $u->email }}</td>
                                <td class="hidden md:table-cell px-3 py-4 sm:px-4 text-slate-600">
                                    @if($u->employee)
                                        {{ $u->employee->name }} ({{ $u->employee->employee_id }})
                                    @else
                                        <span class="text-slate-600">Not linked</span>
                                    @endif
                                </td>
                                <td class="px-3 py-4 sm:px-4"><span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">{{ ['employee' => 'Employee', 'hr' => 'HR', 'it' => 'IT', 'department_manager' => 'Department Head', 'admin' => 'Admin', 'super_admin' => 'Super Admin'][$u->effectiveRole()] ?? $u->effectiveRole() }}</span>
                                    {{-- Per-user rights (Haroon, 2026-12-06):
                                         a small tag when this login holds any
                                         individual grant (plan §4). --}}
                                    @if(in_array((int) $u->id, $extraRightsUserIds ?? [], true))
                                        <a href="{{ route('users.edit', $u) }}#extra-rights" title="See this user's extra rights" class="ml-1 inline-flex items-center rounded-full bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20 hover:bg-sky-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">extra rights</a>
                                    @endif
                                </td>
                                <td class="px-3 py-4 sm:px-4 text-right align-top">
                                    {{-- Password reset (Haroon, 2026-12-06):
                                         shown only when the actor may reset
                                         THIS target (gate with the target -
                                         IT with the grant sees it for
                                         employee targets only). --}}
                                    @can('reset-user-passwords', $u)
                                    <a href="{{ route('users.reset-password', $u) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Reset Password</a>
                                    @endcan
                                    @can('manage-employees')
                                    <a href="{{ route('users.edit', $u) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Edit</a>
                                    @if((int) auth()->id() === (int) $u->id)
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300" title="You cannot delete your own login. Ask another admin.">Your record</span>
                                    @else
                                    <form method="POST" action="{{ route('users.destroy', $u) }}" class="inline" data-confirm="Delete login {{ $u->name }} ({{ $u->email }})? The linked employee record is NOT deleted, only this login. This cannot be undone.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Delete</button>
                                    </form>
                                    @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No users found</p>
                                    <p class="mt-1 text-sm text-slate-600">Add the first login account.</p>
                                    @can('manage-employees')
                                    <a href="{{ route('users.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Add Login</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>

                <div class="mt-4">
                    {{ $users->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
