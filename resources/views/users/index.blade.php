<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-2xl text-slate-900 leading-tight">
            Users (Login Accounts)
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl">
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
                        <input id="search" type="text" name="search" value="{{ $search }}" placeholder="Search by name or email..." aria-label="Search users by name or email" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm w-full sm:w-64">
                        <button type="submit" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Search</button>
                        @if ($search)
                            <a href="{{ route('users.index') }}" class="text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Clear</a>
                        @endif
                    </form>
                    {{-- Round 3 (Team 3 P2): Add/Edit/Delete are manage
                         actions — the list itself is admin-only via the
                         manage-employees gate (UserController::index), and
                         the buttons are hidden from anyone without it
                         instead of showing controls that only 403. --}}
                    @can('manage-employees')
                    <a href="{{ route('users.create') }}" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold text-center shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Add Login</a>
                    @endcan
                </div>

                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Name</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Email</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Linked Employee</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Role</th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($users as $u)
                            <tr class="transition hover:bg-sky-50/50">
                                <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $u->name }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $u->email }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">
                                    @if($u->employee)
                                        {{ $u->employee->name }} ({{ $u->employee->employee_id }})
                                    @else
                                        <span class="text-slate-600">Not linked — no employee record</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $u->effectiveRole() }}</td>
                                <td class="text-right whitespace-nowrap px-6 py-4">
                                    @can('manage-employees')
                                    <a href="{{ route('users.edit', $u) }}" class="text-sky-700 hover:text-sky-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Edit</a>
                                    @if((int) auth()->id() === (int) $u->id)
                                        <span class="text-slate-600 underline cursor-not-allowed">Delete</span> <span class="text-xs text-slate-600">— you cannot delete your own login.</span>
                                    @else
                                    <form method="POST" action="{{ route('users.destroy', $u) }}" class="inline" onsubmit="return confirm('Delete login {{ $u->name }} ({{ $u->email }})? The linked employee record is NOT deleted, only this login. This cannot be undone.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Delete</button>
                                    </form>
                                    @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No users found</p>
                                    <p class="mt-1 text-sm text-slate-600">Add the first login account.</p>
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
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
