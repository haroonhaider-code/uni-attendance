<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            Edit Leave
        </h1>
        <p class="mt-1 text-sm text-slate-600">Update this leave request - dates, type and reason.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-xl p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4" role="alert">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('leaves.update', $leave) }}" class="space-y-5">
                    <h3 class="text-lg font-semibold text-slate-900">Leave Details</h3>
                    <p class="text-xs text-slate-600">* Required</p>
                    @csrf
                    @method('PUT')

                    {{-- P2-19: this banner is only for users who can actually
                         correct dates (admin/HR via canManageLeaves) - the
                         owner of an approved leave gets a 403 from the
                         controller, so showing them "an admin may still
                         correct its dates" promised an action they cannot
                         perform. --}}
                    @if($leave->status !== 'pending' && auth()->user()->canManageLeaves())
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            This leave is already {{ $leave->status }}. An admin may still correct its dates (which sends an approved leave back to pending for fresh approval), but the decision itself changes only through Approve / Reject / Cancel.
                        </div>
                    @endif

                    {{-- Employee fix (2026-12-03): the decision reason
                         (rejection / cancellation note) is shown to the
                         owner here - it was stored but never rendered. --}}
                    @if($leave->decision_note)
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                            <p class="font-semibold text-slate-900">{{ $leave->status === 'rejected' ? 'Rejection reason' : ($leave->status === 'cancelled' ? 'Cancellation reason' : 'Decision note') }}@if($leave->decidedBy)
                             - {{ $leave->decidedBy->name }}@endif</p>
                            <p class="mt-1">{{ $leave->decision_note }}</p>
                        </div>
                    @endif

                    @if($isAdmin ?? false)
                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee *</label>
                        <select id="employee_id" name="employee_id" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('employee_id') aria-invalid="true" aria-describedby="employee_id-error" @enderror>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id', $leave->employee_id) == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }})</option>
                            @endforeach
                        </select>
                        <x-input-error id="employee_id-error" :messages="$errors->get('employee_id')" class="mt-1 w-full" />
                    </div>
                    @else
                    <div>
                        <p class="block text-sm font-medium text-slate-700">Employee</p>
                        <p class="mt-1 text-sm font-semibold text-slate-900">@if($leave->employee?->name){{ $leave->employee->name }}
                        @else<span class="italic text-slate-500">Not set</span>
                        @endif
                         (@if($leave->employee?->employee_id){{ $leave->employee->employee_id }}
                        @else<span class="italic text-slate-500">Not set</span>
                        @endif)</p>
                        <input type="hidden" name="employee_id" value="{{ $leave->employee_id }}">
                    </div>
                    @endif

                    <div>
                        <label for="type" class="block text-sm font-medium text-slate-700">Type *</label>
                        <select id="type" name="type" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('type') aria-invalid="true" aria-describedby="type-error" @enderror>
                            @foreach (['casual', 'earned', 'sick'] as $t)
                                <option value="{{ $t }}" {{ old('type', $leave->type) == $t ? 'selected' : '' }}>{{ ucfirst($t) }}</option>
                            @endforeach
                        </select>
                        <x-input-error id="type-error" :messages="$errors->get('type')" class="mt-1 w-full" />
                    </div>

                    {{-- Master Report 7 (Team 3 P1-11): the edit form showed
                         no leave balance - a user changing dates could not
                         see whether the new dates fit before update()
                         rejected them. Same balance box as create
                         (controller passes balances / pendingByType /
                         takenByType for this leave's employee), guarded
                         with ?? 0 like create. --}}
                    @php $balanceRows = $balances ?? collect(); @endphp
                    <div class="rounded-xl bg-sky-50 px-4 py-3 text-sm text-sky-700 ring-1 ring-inset ring-sky-200">
                        Remaining balance this year - Casual: {{ $balanceRows->get('casual') ? $balanceRows->get('casual')->remaining() : 0 }} ({{ $balanceRows->get('casual') ? $balanceRows->get('casual')->entitled : 0 }} entitled, {{ $balanceRows->get('casual') ? $balanceRows->get('casual')->used : 0 }} used) · Earned: {{ $balanceRows->get('earned') ? $balanceRows->get('earned')->remaining() : 0 }} ({{ $balanceRows->get('earned') ? $balanceRows->get('earned')->entitled : 0 }} / {{ $balanceRows->get('earned') ? $balanceRows->get('earned')->used : 0 }}) · Sick: {{ $balanceRows->get('sick') ? $balanceRows->get('sick')->remaining() : 0 }} ({{ $balanceRows->get('sick') ? $balanceRows->get('sick')->entitled : 0 }} / {{ $balanceRows->get('sick') ? $balanceRows->get('sick')->used : 0 }}).
                        <span class="block text-xs text-slate-600 mt-1">Days reserved by pending leaves - Casual: {{ $pendingByType['casual'] ?? 0 }} · Earned: {{ $pendingByType['earned'] ?? 0 }} · Sick: {{ $pendingByType['sick'] ?? 0 }}. Reserved days are already deducted from the available balance.</span>
                        <span class="block text-xs text-slate-600 mt-1">Approved days taken this year - Casual: {{ $takenByType['casual'] ?? 0 }} · Earned: {{ $takenByType['earned'] ?? 0 }} · Sick: {{ $takenByType['sick'] ?? 0 }}. You cannot request more days than your leave balance.</span>
                    </div>

                    <h3 class="border-t border-slate-200 pt-5 text-lg font-semibold text-slate-900">Dates and Reason</h3>
                    <div>
                        <label for="from_date" class="block text-sm font-medium text-slate-700">From Date *</label>
                        {{-- Fix (Review P1-08): from_date/to_date are Carbon dates - printing
                             the object gave "2026-12-03 00:00:00", which a date input
                             rejects, so the form loaded BLANK. Format Y-m-d explicitly. --}}
                        <input id="from_date" type="date" name="from_date" value="{{ old('from_date', $leave->from_date ? $leave->from_date->format('Y-m-d') : '') }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('from_date') aria-invalid="true" aria-describedby="from_date-error" @enderror>
                        <x-input-error id="from_date-error" :messages="$errors->get('from_date')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="to_date" class="block text-sm font-medium text-slate-700">To Date *</label>
                        <input id="to_date" type="date" name="to_date" value="{{ old('to_date', $leave->to_date ? $leave->to_date->format('Y-m-d') : '') }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('to_date') aria-invalid="true" aria-describedby="to_date-error" @enderror>
                        <x-input-error id="to_date-error" :messages="$errors->get('to_date')" class="mt-1 w-full" />
                    </div>

                    <div class="flex items-start gap-2">
                        <input type="checkbox" id="half_day" name="half_day" value="1" {{ old('half_day', $leave->half_day) ? 'checked' : '' }} class="mt-1 h-5 w-5 rounded border-slate-400 text-sky-700 focus:ring-sky-600">
                        <div>
                            <label for="half_day" class="block text-sm font-medium text-slate-700">Half-day leave</label>
                            <p class="text-xs text-slate-600">Uses 0.5 days. Single day only (From = To), on a working day.</p>
                        </div>
                    </div>
                    <div id="half-period-wrap">
                        <label for="half_period" class="block text-sm font-medium text-slate-700">Which half? (half-day only)</label>
                        <select id="half_period" name="half_period" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('half_period') aria-invalid="true" aria-describedby="half_period-error" @enderror>
                            <option value="">-- Select half --</option>
                            <option value="first_half" {{ old('half_period', $leave->half_period) == 'first_half' ? 'selected' : '' }}>First half (morning)</option>
                            <option value="second_half" {{ old('half_period', $leave->half_period) == 'second_half' ? 'selected' : '' }}>Second half (afternoon)</option>
                        </select>
                        <x-input-error id="half_period-error" :messages="$errors->get('half_period')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Required when Half-day leave is ticked; ignored for a full-day leave.</p>
                    </div>

                    <div>
                        <label for="reason" class="block text-sm font-medium text-slate-700">Reason</label>
                        <textarea id="reason" name="reason" rows="3" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('reason') aria-invalid="true" aria-describedby="reason-error" @enderror>{{ old('reason', $leave->reason) }}</textarea>
                        <x-input-error id="reason-error" :messages="$errors->get('reason')" class="mt-1 w-full" />
                    </div>

                    {{-- Round 4 P0 #1: NO Status dropdown for anyone - the edit form
                         must not offer a decision. Status is read-only here and
                         changes only through the Approve / Reject / Cancel
                         buttons on the list. The form submits NO status field
                         at all; the server ignores any submitted status. --}}
                    <div>
                        <p class="block text-sm font-medium text-slate-700">Status</p>
                        <p class="mt-1 text-sm font-semibold text-slate-900"><span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">{{ ucfirst($leave->status) }}</span></p>
                        <p class="mt-1 text-xs text-slate-600">Status changes only through Approve / Reject / Cancel, never by editing.</p>
                        @if(in_array($leave->status, ['pending', 'head_approved'], true))
                        <p class="mt-2 text-xs text-slate-600"><a href="{{ route('leaves.show', $leave) }}" class="font-semibold text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Decide this leave</a> - approve or reject it on the leave page.</p>
                        @endif
                    </div>

                    <div class="flex gap-3">
                        <x-primary-button>Update Leave</x-primary-button>
                        <a href="{{ route('leaves.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                    </div>

                    <script nonce="{{ $cspNonce ?? '' }}">
                        // Same behaviour as leaves/create: show "Which half?" only when the half-day box is ticked.
                        // The wrap is visible by default in the markup - the script hides it on load when the
                        // box is unchecked, so the field still works with JS off (progressive enhancement).
                        (function () {
                            var box = document.getElementById('half_day');
                            var wrap = document.getElementById('half-period-wrap');
                            if (!box || !wrap) return;
                            wrap.style.display = box.checked ? '' : 'none';
                            box.addEventListener('change', function () { wrap.style.display = box.checked ? '' : 'none'; });
                        })();
                    </script>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
