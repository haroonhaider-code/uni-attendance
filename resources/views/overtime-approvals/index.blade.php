<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Overtime Approvals
        </h2>
        <p class="mt-1 text-sm text-slate-600">Only APPROVED overtime hours count in the payroll export. Pending and rejected entries are shown in the export as unapproved — not counted.</p>
        <p class="mt-2 text-sm"><a href="{{ route('dashboard') }}" class="font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">&larr; Back to Dashboard</a> <span class="text-slate-400 mx-1">·</span> <a href="{{ route('reports.monthly', ['month' => $month]) }}" class="font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Payroll Report</a></p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    <ul class="list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">Record overtime</h3>
                <p class="mt-1 text-xs text-slate-600">Recorded as pending. Approve it for the hours to count in payroll; reject it and the hours never count.</p>
                {{-- Role Testing fix: a self-filer whose login is not
                     linked to an employee record gets no dropdown that
                     can never submit — they see what to do instead. --}}
                @if($employees->isNotEmpty())
                <form method="POST" action="{{ route('overtime-approvals.store') }}" class="mt-4 flex flex-wrap items-end gap-2">
                    @csrf
                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee</label>
                        <select id="employee_id" name="employee_id" required class="mt-1 block border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            <option value="">Select employee</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id') == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="date" class="block text-sm font-medium text-slate-700">Date</label>
                        <input id="date" type="date" name="date" value="{{ old('date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required class="mt-1 block border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>
                    <div>
                        <label for="minutes" class="block text-sm font-medium text-slate-700">Minutes</label>
                        <input id="minutes" type="number" name="minutes" value="{{ old('minutes') }}" min="1" max="720" required class="mt-1 block w-24 border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">Enter minutes, e.g. 90 = 1.5 hours (max 12 hours).</p>
                    </div>
                    <div>
                        <label for="note" class="block text-sm font-medium text-slate-700">Note (optional)</label>
                        <input id="note" type="text" name="note" value="{{ old('note') }}" maxlength="500" class="mt-1 block border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>
                    <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Record Overtime</button>
                </form>
                @else
                <p class="mt-4 text-sm text-slate-600">Your login is not linked to an employee record — ask an admin to link it before filing overtime.</p>
                @endif
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <form method="GET" action="{{ route('overtime-approvals.index') }}" class="flex flex-wrap items-end gap-2">
                    <div>
                        <label for="month" class="block text-sm font-medium text-slate-700">Month</label>
                        <input id="month" type="month" name="month" value="{{ $month }}" class="mt-1 block border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>
                    <div>
                        <label for="status" class="block text-sm font-medium text-slate-700">Status</label>
                        <select id="status" name="status" class="mt-1 block border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            <option value="">All</option>
                            <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>Pending</option>
                            <option value="approved" {{ $status === 'approved' ? 'selected' : '' }}>Approved</option>
                            <option value="rejected" {{ $status === 'rejected' ? 'selected' : '' }}>Rejected</option>
                        </select>
                    </div>
                    <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Filter</button>
                </form>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Date</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Hours</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Note</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Decided By</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($approvals as $a)
                            <tr class="transition hover:bg-slate-50">
                                <td class="whitespace-nowrap px-6 py-4">
                                    <p class="{{ $a->employee ? 'font-semibold text-slate-900' : 'italic text-slate-400' }}">{{ $a->employee?->name ?? 'Not set' }}</p>
                                    @if($a->employee)<p class="text-xs text-slate-600">ID {{ $a->employee->employee_id }}</p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $a->date->format('d M Y') }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $a->hours() }} ({{ $a->minutes }} min)</td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    @if($a->status === 'approved')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Approved</span>
                                    @elseif($a->status === 'rejected')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30"><span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>Rejected</span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Pending</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 {{ $a->note ? 'text-slate-600' : 'italic text-slate-400' }}">{{ $a->note ?? 'Not set' }}@if($a->decision_note)
                                 <span class="block text-xs text-slate-600">Decision: {{ $a->decision_note }}</span>@endif</td>
                                <td class="whitespace-nowrap px-6 py-4 {{ $a->decider ? 'text-slate-600' : 'italic text-slate-400' }}">{{ $a->decider?->name ?? 'Not set' }}</td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    @if($a->isPending())
                                        {{-- Role Testing fix: only Admin/HR
                                             (manage-overtime) ever see the
                                             decision buttons — a self-filer
                                             viewing their own pending entry
                                             sees its status, not buttons
                                             that would only 403. "Pending HR
                                             approval" is liye likha hai — faisla
                                             HR ka baaki hai, Head ka nahi. --}}
                                        @can('manage-overtime')
                                        <form method="POST" action="{{ route('overtime-approvals.approve', $a) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="inline-flex items-center rounded-lg bg-sky-700 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Approve</button>
                                        </form>
                                        <form method="POST" action="{{ route('overtime-approvals.reject', $a) }}" class="inline-flex flex-wrap items-center gap-1">
                                            @csrf
                                            <input type="text" name="decision_note" required maxlength="500" placeholder="Reason (required)" class="w-44 min-w-0 border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm text-xs sm:w-64">
                                            <button type="submit" class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-red-700 shadow-sm ring-1 ring-inset ring-red-300 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Reject</button>
                                        </form>
                                        @else
                                        <span class="text-xs text-slate-600">Pending HR approval</span>
                                        @endcan
                                    @else
                                        <span class="text-xs text-slate-600">Decided {{ $a->decided_at?->format('d M Y') ?? '' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">@if($status)No {{ $status }} overtime entries{{ $month ? ' for '.\Carbon\Carbon::parse($month.'-01')->format('F Y') : '' }}@elseif($month)No overtime entries for {{ \Carbon\Carbon::parse($month.'-01')->format('F Y') }}@else No overtime entries yet @endif</p>
                                    <p class="mt-1 text-sm text-slate-600">Record an entry above — it stays pending until approved.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
                {{-- D30: pagination links (controller now paginates 20/page). --}}
                <div class="mt-4">
                    {{ $approvals->links() }}
                </div>
            </div>

        </div>
    </div>
</x-app-layout>
