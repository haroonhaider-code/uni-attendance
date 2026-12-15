<x-app-layout>
    {{-- Decide panel polish (Haroon, 2026-12-08): faisla panel mein hi hota hai, asal buttons se, aur har maloomat pehli nazar mein dikhti hai. Sirf layout badla hai, route aur validation wahi hain. --}}
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Overtime Approvals
        </h1>
        <p class="mt-1 text-sm text-slate-600">Only APPROVED overtime counts in the payroll export.</p>
        <p class="mt-2 text-sm"><a href="{{ route('dashboard') }}" class="font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a> <span class="text-slate-500 mx-1">·</span> <a href="{{ route('reports.monthly', ['month' => $month]) }}" class="font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Payroll Report</a></p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- UX review must-fix 2 (2026-12-12): success/error ka
                 message ab sirf layout mein ek dafa dikhta hai.
                 Yahan apna block dobara NAHI lagana, warna wohi
                 message do dafa aayega. --}}

            @if ($errors->any())
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                    <ul class="list-disc list-inside">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <h3 class="text-lg font-semibold text-slate-900">Record overtime</h3>
                <p class="mt-1 text-xs text-slate-600">New entries start as Pending. * Required</p>
                {{-- Role Testing fix: a self-filer whose login is not
                     linked to an employee record gets no dropdown that
                     can never submit - they see what to do instead. --}}
                @if($employees->isNotEmpty())
                <form method="POST" action="{{ route('overtime-approvals.store') }}" class="mt-4 flex flex-wrap items-end gap-2">
                    @csrf
                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee *</label>
                        <select id="employee_id" name="employee_id" required class="mt-1 block border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('employee_id') aria-invalid="true" aria-describedby="employee_id-error" @enderror>
                            <option value="">Select employee</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id') == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }})</option>
                            @endforeach
                        </select>
                        <x-input-error id="employee_id-error" :messages="$errors->get('employee_id')" class="mt-1 w-full" />
                    </div>
                    <div>
                        <label for="date" class="block text-sm font-medium text-slate-700">Date *</label>
                        <input id="date" type="date" name="date" value="{{ old('date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required class="mt-1 block border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('date') aria-invalid="true" aria-describedby="date-error" @enderror>
                        <x-input-error id="date-error" :messages="$errors->get('date')" class="mt-1 w-full" />
                    </div>
                    <div>
                        <label for="minutes" class="block text-sm font-medium text-slate-700">Minutes *</label>
                        <input id="minutes" type="number" name="minutes" value="{{ old('minutes') }}" min="1" max="720" required class="mt-1 block w-24 border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('minutes') aria-invalid="true" aria-describedby="minutes-error" @enderror>
                        <x-input-error id="minutes-error" :messages="$errors->get('minutes')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Enter minutes, e.g. 90 = 1.5 hours (max 12 hours).</p>
                    </div>
                    <div>
                        <label for="note" class="block text-sm font-medium text-slate-700">Note (optional)</label>
                        <input id="note" type="text" name="note" value="{{ old('note') }}" maxlength="500" class="mt-1 block border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('note') aria-invalid="true" aria-describedby="note-error" @enderror>
                        <x-input-error id="note-error" :messages="$errors->get('note')" class="mt-1 w-full" />
                    </div>
                    <x-primary-button>Record Overtime</x-primary-button>
                </form>
                @else
                <p class="mt-4 text-sm text-slate-600">Your login is not linked to an employee record - ask an admin to link it before filing overtime.</p>
                @endif
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <form method="GET" action="{{ route('overtime-approvals.index') }}" class="flex flex-wrap items-end gap-2">
                    <div>
                        <label for="month" class="block text-sm font-medium text-slate-700">Month</label>
                        <input id="month" type="month" name="month" value="{{ $month }}" class="mt-1 block border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11">
                    </div>
                    <div>
                        <label for="status" class="block text-sm font-medium text-slate-700">Status</label>
                        <select id="status" name="status" class="mt-1 block border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11">
                            <option value="">All</option>
                            <option value="pending" {{ $status === 'pending' ? 'selected' : '' }}>Pending</option>
                            <option value="approved" {{ $status === 'approved' ? 'selected' : '' }}>Approved</option>
                            <option value="rejected" {{ $status === 'rejected' ? 'selected' : '' }}>Rejected</option>
                        </select>
                    </div>
                    <x-primary-button>Filter</x-primary-button>
                    @if(request()->filled('month') || request()->filled('status'))
                        <a href="{{ route('overtime-approvals.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                    @endif
                </form>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Overtime</th>
                            <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Note</th>
                            <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Decision</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                        @forelse($approvals as $a)
                            {{-- Decide panel (Haroon, 2026-12-07): har entry ki
                                 apni tbody hai jis par Alpine ka open state hai,
                                 is liye Decide button sirf usi row ka panel
                                 kholta hai. Faisla panel mein hota hai, table
                                 ke aakhri cell mein ghusa hua nahi. --}}
                            @php $canDecideOt = $a->isPending() && auth()->user()->can('manage-overtime'); @endphp
                            <tbody x-data="{ open: false }" class="divide-y divide-slate-100 bg-white">
                            <tr class="transition hover:bg-slate-50">
                                <td class="px-4 py-3">
                                    <p class="{{ $a->employee ? 'font-semibold text-slate-900' : 'italic text-slate-500' }}">{{ $a->employee?->name ?? 'Not set' }}</p>
                                    @if($a->employee)<p class="text-xs text-slate-600">ID {{ $a->employee->employee_id }}</p>
                                    @endif
                                
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $a->note ?? '-' }} &middot; {{ ucfirst($a->status) }}</span>
                                </td>
                                <td class="px-4 py-3 text-slate-600">
                                    <p>{{ $a->date->format('d M Y') }}</p>
                                    <p class="text-xs">{{ $a->hours() }} ({{ $a->minutes }} min)</p>
                                </td>
                                <td class="break-words hidden md:table-cell px-4 py-3 {{ $a->note ? 'text-slate-600' : 'italic text-slate-500' }}">{{ $a->note ?? '-' }}</td>
                                <td class="hidden md:table-cell px-4 py-3">
                                    @if($a->status === 'approved')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Approved</span>
                                    @elseif($a->status === 'rejected')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30"><span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>Rejected</span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Pending</span>
                                    @endif
                                    @if($a->status === 'pending')
                                        <p class="mt-1 text-sm font-semibold text-slate-900">Awaiting decision</p>
                                    @else
                                        @if($a->decider)<p class="mt-1 text-sm font-semibold text-slate-900">By {{ $a->decider->name }}</p>@endif
                                        @if($a->decided_at)<p class="text-xs text-slate-600">{{ $a->decided_at->format('d M Y') }}</p>@endif
                                        @if($a->decision_note)<p class="mt-1 text-xs text-slate-600">{{ $a->decision_note }}</p>@endif
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right align-top">
                                    @if($canDecideOt)
                                        <x-primary-button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'" class="gap-1">Decide <svg class="h-3.5 w-3.5 transition-transform" :class="{ 'rotate-180': open }" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg></x-primary-button>
                                    @elseif($a->isPending())
                                        <span class="text-xs text-slate-600">Pending HR approval</span>
                                    @endif
                                </td>
                            </tr>
                            @if($canDecideOt)
                            <tr :class="{ 'hidden': ! open }">
                                <td colspan="5" class="bg-slate-50 px-4 py-4">
                                    <p class="text-sm font-semibold text-slate-900">Decide: @if($a->employee?->name){{ $a->employee->name }}@else<span class="italic text-slate-500">Not set</span>@endif, {{ $a->date->format('d M Y') }}, {{ $a->hours() }}</p>
                                    <div class="mt-3 flex flex-col gap-4 sm:flex-row sm:gap-8">
                                        <form method="POST" action="{{ route('overtime-approvals.approve', $a) }}" class="flex flex-col gap-1">
                                            @csrf
                                            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Approve</button>
                                        </form>
                                        <form method="POST" action="{{ route('overtime-approvals.reject', $a) }}" class="flex flex-col gap-1">
                                            @csrf
                                            <label for="reject-note-{{ $a->id }}" class="text-xs font-semibold text-slate-700">Rejection reason</label>
                                            <span class="flex flex-wrap items-center gap-2">
                                                <input id="reject-note-{{ $a->id }}" type="text" name="decision_note" required maxlength="500" placeholder="Reason (required)" aria-label="Rejection reason" class="w-full rounded-lg sm:w-56 border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 py-2 px-3 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="reject-note-{{ $a->id }}-error" @enderror>
                                                <x-input-error id="reject-note-{{ $a->id }}-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                                                <x-danger-button>Reject</x-danger-button>
                                            </span>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            @endif
                            </tbody>
                        @empty
                            <tbody class="divide-y divide-slate-100 bg-white">
                            <tr>
                                <td colspan="5" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">@if($status)No {{ $status }} overtime entries{{ $month ? ' for '.\Carbon\Carbon::parse($month.'-01')->format('F Y') : '' }}@elseif($month)No overtime entries for {{ \Carbon\Carbon::parse($month.'-01')->format('F Y') }}@else No overtime entries yet @endif</p>
                                    <p class="mt-1 text-sm text-slate-600">Record an entry above - it stays pending until approved.</p>
                                </td>
                            </tr>
                            </tbody>
                        @endforelse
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
