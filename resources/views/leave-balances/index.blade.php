{{--
    leave-balances/index.blade.php - v5 PROFESSIONAL (Senior team, 2026-12-03).
    NEW view (Panel Round 2, P1 #8). HR/admin adjust ENTITLED days per
    employee/type/year. `used` is shown but never editable here.
--}}
<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Leave Entitlements - {{ $year }}
        </h1>
        <p class="mt-1 text-sm text-slate-600">Only entitled days can be changed here. Used days move only when a leave is decided.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <form method="GET" action="{{ route('leave-balances.index') }}" class="flex flex-wrap items-center gap-2">
                <label for="year" class="text-sm font-medium text-slate-700">Year</label>
                <input id="year" type="number" name="year" value="{{ $year }}" min="2020" max="2100" class="w-28 rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 min-h-11">
                {{-- F56: employee / department search. --}}
                <label for="search" class="sr-only">Search employees by name or ID</label>
                <input id="search" type="text" name="search" value="{{ $search ?? '' }}" placeholder="Search by name or Employee ID..." aria-label="Search employees by name or ID" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm w-full sm:w-64 min-h-11">
                <label for="department_id" class="sr-only">Filter by department</label>
                <select id="department_id" name="department_id" aria-label="Filter by department" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11">
                    <option value="">All departments</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" {{ (string) ($departmentId ?? '') === (string) $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                    @endforeach
                </select>
                <x-primary-button>Filter</x-primary-button>
                @if (($search ?? null) || ($departmentId ?? null))
                    <a href="{{ route('leave-balances.index', ['year' => $year]) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                @endif
            </form>

            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Entitled (days)</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Used (days)</th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Remaining (days)</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($employees as $employee)
                                @foreach(['casual' => 'Casual', 'earned' => 'Earned', 'sick' => 'Sick'] as $type => $label)
                                    @php $b = ($balances[$employee->id] ?? collect())[$type] ?? null; @endphp
                                    <tr class="hover:bg-slate-50">
                                        @if($loop->first)
                                            <td class="px-4 py-4 font-semibold text-slate-900" rowspan="3">
                                                {{ $employee->name }}
                                                <span class="block text-xs font-normal text-slate-600">ID {{ $employee->employee_id }}</span>
                                            </td>
                                        @endif
                                        <td class="hidden md:table-cell px-4 py-4 text-slate-600">{{ $label }}</td>
                                        @if($b)
                                            <td class="px-4 py-4 text-right tabular-nums">
                                                @can('manage-leave-balances')
                                                <form method="POST" action="{{ route('leave-balances.update', $b) }}" class="flex flex-wrap items-center justify-end gap-2">
                                                    @csrf
                                                    @method('PATCH')
                                                    <label for="entitled-{{ $b->id }}" class="sr-only">Entitled {{ $label }} days for {{ $employee->name }} *</label>
                                                    <input id="entitled-{{ $b->id }}" type="number" name="entitled" required value="{{ $b->entitled }}" min="0" max="365" step="0.5" class="w-16 rounded-lg sm:w-20 border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 min-h-11" @error('entitled') aria-invalid="true" aria-describedby="entitled-{{ $b->id }}-error" @enderror>
                                                    <x-input-error id="entitled-{{ $b->id }}-error" :messages="$errors->get('entitled')" class="mt-1 w-full" />
                                                    <x-primary-button>Save</x-primary-button>
                                                </form>
                                                @else
                                                <span class="text-slate-900">{{ $b->entitled }}</span>
                                                @endcan
                                            
<span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $label }}</span>
</td>
                                            <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums text-slate-600">{{ $b->used }}</td>
                                            <td class="px-4 py-4 text-right tabular-nums font-semibold text-slate-900">{{ $b->remaining() }}
<span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $b->used }} used</span>
</td>
                                        @else
                                            {{-- P1 Perf: the index GET no longer creates
                                                 missing rows - HR creates one here
                                                 (POST), with the default entitlement
                                                 pre-filled. --}}
                                            <td class="px-4 py-4 text-right tabular-nums">
                                                @can('manage-leave-balances')
                                                <form method="POST" action="{{ route('leave-balances.store') }}" class="flex flex-wrap items-center justify-end gap-2">
                                                    @csrf
                                                    <input type="hidden" name="employee_id" value="{{ $employee->id }}">
                                                    <input type="hidden" name="year" value="{{ $year }}">
                                                    <input type="hidden" name="type" value="{{ $type }}">
                                                    <label for="entitled-new-{{ $employee->id }}-{{ $type }}" class="sr-only">Entitled {{ $label }} days for {{ $employee->name }} *</label>
                                                    <input id="entitled-new-{{ $employee->id }}-{{ $type }}" type="number" name="entitled" required value="{{ \App\Models\LeaveBalance::DEFAULT_ENTITLEMENT[$type] }}" min="0" max="365" class="w-16 rounded-lg sm:w-20 border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 min-h-11" @error('entitled') aria-invalid="true" aria-describedby="entitled-new-{{ $employee->id }}-{{ $type }}-error" @enderror>
                                                    <x-input-error id="entitled-new-{{ $employee->id }}-{{ $type }}-error" :messages="$errors->get('entitled')" class="mt-1 w-full" />
                                                    <x-primary-button>Create</x-primary-button>
                                                    <span class="text-xs text-slate-500">Not saved yet</span>
                                                </form>
                                                @else
                                                {{-- Round 3 (Team 3 P2): a read-only viewer saw
                                                     the DEFAULT entitlement (e.g. 15) as if it
                                                     were a real balance - but no row exists yet,
                                                     so nothing is entitled. Show "Not set" instead. --}}
                                                <span class="italic text-slate-500">Not set</span>
                                                @endcan
                                            
<span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $label }}</span>
</td>
                                            <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums italic text-slate-500">Not set</td>
                                            <td class="px-4 py-4 text-right tabular-nums italic text-slate-500">Not set</td>
                                        @endif
                                        <td class="hidden md:table-cell px-4 py-4"></td>
                                    </tr>
                                @endforeach
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-12 text-center">
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No active employees</p>
                                        <p class="mt-1 text-sm text-slate-600">Add an employee first - then create their balances with the Create button.</p>
                                        <a href="{{ route('employees.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Add Employee</a>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{-- F56: cap notice table ke footer mein - pehle filter row ke neeche daba hua tha. --}}
                @if(($activeTotal ?? 0) > count($employees ?? []))
                <div class="border-t border-slate-100 px-6 py-3">
                    <p class="text-sm text-slate-600">Showing {{ count($employees) }} of {{ $activeTotal }} active employees (list capped at 500).</p>
                </div>
                @endif
            </section>
            {{-- Inactive employees in a second
                 section, clearly labelled, READ-ONLY. These rows are
                 history (a leaver's used days stay on file); no Create /
                 Save form is offered here, and the controller refuses
                 any store/update for an inactive employee server-side. --}}
            @if(($inactiveEmployees ?? collect())->isNotEmpty())
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">Inactive employees - read-only (left staff)</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Balances kept for history only. Entitlements cannot be set or changed for inactive employees.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee (inactive)</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Entitled (days)</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Used (days)</th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Remaining (days)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @foreach($inactiveEmployees as $employee)
                                @foreach(['casual' => 'Casual', 'earned' => 'Earned', 'sick' => 'Sick'] as $type => $label)
                                    @php $b = ($inactiveBalances[$employee->id] ?? collect())[$type] ?? null; @endphp
                                    <tr class="hover:bg-slate-50">
                                        @if($loop->first)
                                            <td class="px-4 py-4 font-semibold text-slate-900" rowspan="3">
                                                {{ $employee->name }}
                                                <span class="block text-xs font-normal text-slate-600">ID {{ $employee->employee_id }} · Inactive</span>
                                            </td>
                                        @endif
                                        <td class="px-4 py-4 text-slate-600">{{ $label }}</td>
                                        <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums {{ $b ? 'text-slate-600' : 'italic text-slate-500' }}">{{ $b ? $b->entitled : 'Not set' }}</td>
                                        <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums {{ $b ? 'text-slate-600' : 'italic text-slate-500' }}">{{ $b ? $b->used : 'Not set' }}</td>
                                        <td class="px-4 py-4 text-right tabular-nums {{ $b ? 'font-semibold text-slate-900' : 'italic text-slate-500' }}">{{ $b ? $b->remaining() : 'Not set' }}
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $b ? $b->entitled . ' entitled - ' . $b->used . ' used' : '' }}</span>
                                </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{-- F56: cap notice table ke footer mein. --}}
                @if(($inactiveTotal ?? 0) > count($inactiveEmployees ?? []))
                <div class="border-t border-slate-100 px-6 py-3">
                    <p class="text-sm text-slate-600">Showing {{ count($inactiveEmployees) }} of {{ $inactiveTotal }} inactive employees (list capped at 500).</p>
                </div>
                @endif
            </section>
            @endif

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
