<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-900 leading-tight">
            Edit Leave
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

                <form method="POST" action="{{ route('leaves.update', $leave) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    @if($isAdmin)
                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee *</label>
                        <select id="employee_id" name="employee_id" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id', $leave->employee_id) == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }})</option>
                            @endforeach
                        </select>
                    </div>
                    @else
                    {{-- Non-admin sees ONLY their own name (read-only) — the
                         full staff list is never shown here (Panel Round 3). --}}
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Employee *</label>
                        <p class="mt-1 text-sm font-semibold text-slate-900">{{ $leave->employee?->name ?? '—' }} ({{ $leave->employee?->employee_id ?? '—' }})</p>
                        <input type="hidden" name="employee_id" value="{{ $leave->employee_id }}">
                    </div>
                    @endif

                    <div>
                        <label for="type" class="block text-sm font-medium text-slate-700">Type *</label>
                        <select id="type" name="type" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            @foreach (['casual', 'earned', 'sick'] as $t)
                                <option value="{{ $t }}" {{ old('type', $leave->type) == $t ? 'selected' : '' }}>{{ ucfirst($t) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="from_date" class="block text-sm font-medium text-slate-700">From Date *</label>
                        <input id="from_date" type="date" name="from_date" value="{{ old('from_date', $leave->from_date) }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="to_date" class="block text-sm font-medium text-slate-700">To Date *</label>
                        <input id="to_date" type="date" name="to_date" value="{{ old('to_date', $leave->to_date) }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                    </div>

                    <div>
                        <label for="reason" class="block text-sm font-medium text-slate-700">Reason</label>
                        <textarea id="reason" name="reason" rows="3" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">{{ old('reason', $leave->reason) }}</textarea>
                    </div>

                    {{-- Status is READ-ONLY here (Panel Round 3): the old
                         Status dropdown was a self-approval bypass — an
                         admin could approve their own leave from this form
                         with no blockSelfDecision() and no decided_by/at.
                         Status changes ONLY via Approve / Reject / Cancel
                         on the leaves list. --}}
                    <div>
                        <span class="block text-sm font-medium text-slate-700">Status</span>
                        <p class="mt-1">
                            @if($leave->status === 'pending')<span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Pending</span>@elseif($leave->status === 'approved')<span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Approved</span>@elseif($leave->status === 'rejected')<span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30"><span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>Rejected</span>@elseif($leave->status === 'cancelled')<span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300"><span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span>Cancelled</span>@else<span class="text-slate-600">{{ $leave->status }}</span>@endif
                        </p>
                        <p class="mt-1 text-xs text-slate-600">Status yahan se nahi badalta — Approve / Reject / Cancel leaves list par hota hai.</p>
                        @if($leave->status === 'approved')
                            <p class="mt-1 text-xs text-slate-600">Approved leave ki dates barhane par balance dobara check hoti hai.</p>
                        @endif
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-600 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Update Leave</button>
                        <a href="{{ route('leaves.index') }}" class="text-sm text-slate-600 underline self-center">Cancel</a>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
