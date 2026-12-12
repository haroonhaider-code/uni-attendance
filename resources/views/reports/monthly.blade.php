<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            Monthly Attendance Report
        </h1>
        <p class="mt-1 text-sm text-slate-600">Payroll-ready monthly summary per employee. Present, late, early-out, absent, leave days and overtime.@if($is_own_only ?? false) <strong class="text-sky-700">Showing your own record only.</strong>@elseif($is_department_manager ?? false) <strong class="text-sky-700">Showing your department only.</strong>@endif</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-4 sm:p-6">
                <form method="GET" action="{{ route('reports.monthly') }}" class="flex flex-wrap items-end gap-2">
                    <div>
                        <label for="month" class="block text-sm font-medium text-slate-700">Month</label>
                        <input id="month" type="month" name="month" value="{{ $month }}" aria-label="Report month" class="mt-1 block border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11">
                    </div>
                    @if(! ($is_own_only ?? false))
                    <div>
                        <label for="department_id" class="block text-sm font-medium text-slate-700">Department</label>
                        <select id="department_id" name="department_id" aria-label="Filter by department" class="mt-1 block border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11">
                            {{-- P2-10: a department manager must NOT see an
                                 "All departments" option - compute() forces
                                 their own department, so selecting it
                                 silently showed only their department
                                 while claiming "All". --}}
                            @if(! ($is_department_manager ?? false))
                            <option value="">All departments</option>
                            @endif
                            @foreach ($departments as $d)
                                <option value="{{ $d->id }}" {{ $department_id == $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <x-primary-button>Filter</x-primary-button>
                    @if(request()->filled('month') || request()->filled('department_id'))
                        <a href="{{ route('reports.monthly') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                    @endif
                    <a href="{{ route('reports.payroll.csv', ['month' => $month, 'department_id' => $department_id]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">@if($is_own_only ?? false)Download my report (CSV)@else Download Payroll CSV @endif</a>
                    @can('manage-overtime')
                    <a href="{{ route('overtime-approvals.index', ['month' => $month]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Overtime Approvals</a>
                    @endcan
                </form>
                <details class="mt-4">
                    <summary class="cursor-pointer text-sm font-semibold text-sky-700">How this report is calculated</summary>
                    <p class="mt-2 text-xs text-slate-600">OT (Approved) = Admin/HR-approved overtime only. OT (Unapproved) is never counted. Absent = working days - present - approved leave. Late = first-in after late time + grace. Total Hours = last Out - first In; Effective Hours = paired In to Out spans.</p>
                </details>
            </div>

            {{-- P2-10: a future month is a "no data yet" state, not a
                 month label with partial working days - the table below
                 is all zeros because the month has not started. --}}
            @if($is_future_month ?? false)
            <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                <p class="font-semibold text-slate-900">Future month - no data yet.</p>
                <p class="mt-1">{{ \Carbon\Carbon::parse($month)->format('F Y') }} has not started, so there is no attendance to report. Working days, present, late and absent are all 0 - pick the current or a past month for a real report.</p>
            </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-4 sm:p-6">
                                {{-- Phone par 11 column wali table side-scroll karti thi, is liye
                     phone par har employee ka stacked card hai aur table sirf
                     md se upar hai. Dono ek hi $rows se bante hain, koi number
                     phone par ghayab nahi hota aur desktop table waisi hi hai. --}}
                <div class="space-y-3 md:hidden">
                    @forelse($rows as $row)
                        <div class="rounded-lg border border-slate-200 p-4">
                            <p class="font-semibold text-slate-900">{{ $row['name'] }}</p>
                            <p class="text-xs text-slate-600">ID {{ $row['employee_id'] }} &middot; {{ $row['department'] }}</p>
                            <dl class="mt-3 grid grid-cols-3 gap-3 text-center">
                                <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Working</dt><dd class="font-semibold tabular-nums text-slate-900">{{ $row['working_days'] }}</dd></div>
                                <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Present</dt><dd class="font-semibold tabular-nums text-slate-900">{{ $row['present_days'] }}</dd></div>
                                <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Half</dt><dd class="font-semibold tabular-nums text-slate-900">{{ $row['half_days'] }}</dd></div>
                                <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Late</dt><dd class="font-semibold tabular-nums text-slate-900">{{ $row['late_days'] }}</dd></div>
                                <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Early</dt><dd class="font-semibold tabular-nums text-slate-900">{{ $row['early_out_days'] }}</dd></div>
                                <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Missing</dt><dd class="font-semibold tabular-nums text-slate-900">{{ $row['missing_out_days'] }}</dd></div>
                                <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Absent</dt><dd class="font-semibold tabular-nums text-slate-900">{{ $row['absent_days'] }}</dd></div>
                                <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Leave (days)</dt><dd class="font-semibold tabular-nums text-slate-900">C {{ $row['leave_casual'] }} &middot; E {{ $row['leave_earned'] }} &middot; S {{ $row['leave_sick'] }}</dd></div>
                                <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">OT (h)</dt><dd class="font-semibold tabular-nums text-slate-900">Appr {{ $row['ot_hours_approved'] }} h</dd><dd class="text-xs tabular-nums text-slate-600">Unappr {{ $row['ot_hours_unapproved'] }} h</dd></div>
                                <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Hours</dt><dd class="font-semibold tabular-nums text-slate-900">Total {{ $row['total_hours'] }}</dd><dd class="text-xs tabular-nums text-slate-600">Eff {{ $row['effective_hours'] }}</dd></div>
                            </dl>
                        </div>
                    @empty
                        <p class="py-6 text-center text-sm font-semibold text-slate-900">No employees for this report</p>
                    @endforelse
                </div>
                <div class="hidden overflow-x-auto md:block">

                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Working</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Present</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Half</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Late</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Early</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Missing</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Absent</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Leave (days)</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">OT (h)</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Hours</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($rows as $row)
                            <tr class="transition hover:bg-slate-50">
                                <td class="px-4 py-4">
                                    <p class="font-semibold text-slate-900">{{ $row['name'] }}</p>
                                    <p class="text-xs text-slate-600">ID {{ $row['employee_id'] }} &middot; {{ $row['department'] }}</p>
                                </td>
                                <td class="px-4 py-4 text-right tabular-nums text-slate-600">{{ $row['working_days'] }}</td>
                                <td class="px-4 py-4 text-right tabular-nums text-slate-600">{{ $row['present_days'] }}</td>
                                <td class="px-4 py-4 text-right tabular-nums text-slate-600">{{ $row['half_days'] }}</td>
                                <td class="px-4 py-4 text-right tabular-nums text-slate-600">{{ $row['late_days'] }}</td>
                                <td class="px-4 py-4 text-right tabular-nums text-slate-600">{{ $row['early_out_days'] }}</td>
                                <td class="px-4 py-4 text-right tabular-nums text-slate-600">{{ $row['missing_out_days'] }}</td>
                                <td class="px-4 py-4 text-right tabular-nums text-slate-600">{{ $row['absent_days'] }}</td>
                                <td class="px-4 py-4 text-right tabular-nums text-slate-600">C {{ $row['leave_casual'] }} &middot; E {{ $row['leave_earned'] }} &middot; S {{ $row['leave_sick'] }}</td>
                                <td class="px-4 py-4 text-right tabular-nums text-slate-600">
                                    <p>Appr {{ $row['ot_hours_approved'] }} h</p>
                                    <p class="text-xs">Unappr {{ $row['ot_hours_unapproved'] }} h</p>
                                </td>
                                <td class="px-4 py-4 text-right tabular-nums text-slate-600">
                                    <p>Total {{ $row['total_hours'] }}</p>
                                    <p class="text-xs">Eff {{ $row['effective_hours'] }}</p>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No employees for this report</p>
                                    <p class="mt-1 text-sm text-slate-600">@if($is_own_only ?? false)No record for you this month.@else Add employees first, or try a different department filter. @endif</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
