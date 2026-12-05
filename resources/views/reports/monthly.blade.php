<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-2xl text-slate-900 leading-tight">
            Monthly Attendance Report
        </h2>
                <p class="mt-1 text-sm text-slate-600">Payroll-ready monthly summary per employee. Present, late, early-out, absent, leave days and overtime.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <form method="GET" action="{{ route('reports.monthly') }}" class="flex flex-wrap items-end gap-2">
                    <div>
                        <label for="month" class="block text-sm font-medium text-slate-700">Month</label>
                        <input id="month" type="month" name="month" value="{{ $month }}" aria-label="Report month" class="mt-1 block border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>
                    @if(! ($is_own_only ?? false)) {{-- Department filter sirf admin/HR ko dikhta hai — apna record dekhne wale (own-only) ko nahi; department manager ko filter dikhta hai magar 'All departments' option ke baghair (neeche dekhein). --}}
                    <div>
                        <label for="department_id" class="block text-sm font-medium text-slate-700">Department</label>
                        <select id="department_id" name="department_id" aria-label="Filter by department" class="mt-1 block border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                                                        {{-- Department manager ko 'All departments' option NAHI
                                dikhni chahiye — compute() us ki apni
                                department force karta hai, to ye option
                                select karne par bhi sirf us ki
                                department dikhti, jab ke label 'All' kehta. --}}
                            @if(! ($is_department_manager ?? false))
                            <option value="">All departments</option>
                            @endif
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}" {{ $department_id == $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Show Report</button>
                    <a href="{{ route('reports.payroll.csv', ['month' => $month, 'department_id' => $department_id]) }}" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Download Payroll CSV</a>
                    @can('manage-overtime') {{-- Overtime Approvals link sirf un ko dikhta hai jin ke paas manage-overtime gate hai (admin/HR). --}}
                    <a href="{{ route('overtime-approvals.index', ['month' => $month]) }}" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Overtime Approvals</a>
                    @endcan
                </form>
                @if($is_own_only ?? false) {{-- Scope note — batata hai ke report kis ki hai: sirf apna record, ya sirf apni department. --}}
                <p class="mt-4 text-xs font-semibold text-sky-700">Showing your own record only.</p>
                @elseif($is_department_manager ?? false)
                <p class="mt-4 text-xs font-semibold text-sky-700">Showing your department only.</p>
                @endif
                <p class="mt-4 text-xs text-slate-600">Payroll export — days and hours only, no salary and no per-day rate. Computed from recorded punches; OT (Approved) = Admin/HR-approved overtime only — OT (Unapproved) is raw after-shift time minus approved, shown for transparency and NOT counted. Working days are Mon–Fri ({{ $working_days }} in this month, up to today for the current month), holidays and weekends excluded. Absent = working days − present days − approved leave days (never below 0). Late = first-in after shift late time + grace. Early out = last-out before shift minimum exit time. Missing Out = days with an In punch but no Out punch. Leave days count working days only (half-day leave = 0.5). Total Hours = full span on site (last Out − first In); Effective Hours = paired In→Out spans.</p> {{-- Hisaab ke usool: payroll export mein sirf din aur ghante hain, salary ya per-day rate nahi. OT (Approved) = sirf Admin/HR-approved overtime; OT (Unapproved) sirf shaffafiyat ke liye dikhta hai, count nahi hota. Absent = working days − present − approved leave (kabhi 0 se neeche nahi). --}}
            </div>

                        {{-- Future month 'no data yet' state hai — month shuru
                hi nahi hua, is liye neeche wali table ke saare
                zero asal data nahi, sirf khaali hisaab hain. --}}
            @if($is_future_month ?? false)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                <p class="font-semibold text-slate-900">Future month — no data yet.</p>
                <p class="mt-1">{{ $month }} has not started, so there is no attendance to report. Working days, present, late and absent are all 0 — pick the current or a past month for a real report.</p>
            </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Department</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Working Days</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Present</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Half Days</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Late</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Early Out</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Missing Out</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Absent</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Casual</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Earned</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Sick</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">OT Approved</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">OT Unapproved</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Total Hours</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Effective Hours</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($rows as $row)
                            <tr class="transition hover:bg-slate-50">
                                <td class="whitespace-nowrap px-6 py-4">
                                    <p class="font-semibold text-slate-900">{{ $row['name'] }}</p>
                                    <p class="text-xs text-slate-600">ID {{ $row['employee_id'] }}</p>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['department'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['working_days'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['present_days'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['half_days'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['late_days'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['early_out_days'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['missing_out_days'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['absent_days'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['leave_casual'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['leave_earned'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['leave_sick'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['ot_hours_approved'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['ot_hours_unapproved'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['total_hours'] }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $row['effective_hours'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="16" class="px-6 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No employees for this report</p>
                                    <p class="mt-1 text-sm text-slate-600">Add employees first, or try a different department filter.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
