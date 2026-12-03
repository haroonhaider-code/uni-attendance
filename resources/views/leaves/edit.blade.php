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

                    @if($leave->status !== 'pending')
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            This leave is already {{ $leave->status }}. An admin may still correct its dates, but the decision itself changes only through Approve / Reject.
                        </div>
                    @endif

                    @if($isAdmin ?? false)
                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee *</label>
                        <select id="employee_id" name="employee_id" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id', $leave->employee_id) == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }})</option>
                            @endforeach
                        </select>
                    </div>
                    @else
                    <div>
                        <p class="block text-sm font-medium text-slate-700">Employee</p>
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

                    @if($isAdmin ?? false)
                    <div>
                        <label for="status" class="block text-sm font-medium text-slate-700">Status *</label>
                        <select id="status" name="status" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            @foreach (['pending', 'approved', 'rejected'] as $s)
                                <option value="{{ $s }}" {{ old('status', $leave->status) == $s ? 'selected' : '' }}>{{ ucfirst($s) }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-500">Approving here follows the same rules as the Approve button — you cannot approve your own leave, and the balance is re-checked.</p>
                    </div>
                    @else
                    <div>
                        <p class="block text-sm font-medium text-slate-700">Status</p>
                        <p class="mt-1 text-sm font-semibold text-slate-900">{{ ucfirst($leave->status) }}</p>
                        <input type="hidden" name="status" value="{{ $leave->status }}">
                    </div>
                    @endif

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-600 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Update Leave</button>
                        <a href="{{ route('leaves.index') }}" class="text-sm text-slate-600 underline self-center">Cancel</a>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
