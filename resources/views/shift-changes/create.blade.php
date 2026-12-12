<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Request Shift Change
        </h1>
        <p class="mt-1 text-sm text-slate-600">Your department head approves first, then HR - only the final approval changes your shift.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4" role="alert">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('shift-changes.store') }}" class="space-y-4">
                    @csrf
                    <p class="text-xs text-slate-600">* Required</p>

                    @if(! ($canDecide ?? false) && ! $myEmployee)
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                            Your account is not linked to any employee record yet - you cannot request a shift change. Please ask an admin to link your account first.
                        </div>
                    @endif

                    @if($canDecide ?? false)
                    <div>
                        <label for="employee_id" class="block text-sm font-medium text-slate-700">Employee *</label>
                        <select id="employee_id" name="employee_id" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('employee_id') aria-invalid="true" aria-describedby="employee_id-error" @enderror>
                            <option value="">-- Select --</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" {{ old('employee_id') == $e->id ? 'selected' : '' }}>{{ $e->name }} ({{ $e->employee_id }}) - {{ $e->shift?->name ?? 'No shift' }}</option>
                            @endforeach
                        </select>
                        <x-input-error id="employee_id-error" :messages="$errors->get('employee_id')" class="mt-1 w-full" />
                    </div>
                    @else
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Employee *</label>
                        @if($myEmployee)<p class="mt-1 text-sm font-semibold text-slate-900">{{ $myEmployee->name }} ({{ $myEmployee->employee_id }})</p>
                        @else<p class="mt-1 text-sm italic text-slate-500">Not set</p>
                        @endif
                        <input type="hidden" name="employee_id" value="{{ $myEmployee?->id }}">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-slate-700">Current Shift</label>
                        <p class="mt-1 text-sm font-semibold text-slate-900">{{ $myEmployee?->shift?->name ?? 'No shift assigned' }}</p>
                    </div>
                    @endif

                    <div>
                        <label for="to_shift_id" class="block text-sm font-medium text-slate-700">Requested Shift *</label>
                        <select id="to_shift_id" name="to_shift_id" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('to_shift_id') aria-invalid="true" aria-describedby="to_shift_id-error" @enderror>
                            <option value="">-- Select --</option>
                            @foreach ($shifts as $s)
                                {{-- For a self-filer the current shift is known
                                     ($myEmployee->shift) - mark it and disable
                                     it so it cannot be picked. When filing for
                                     someone else the current shift is not known
                                     here (the employee is picked in a separate
                                     dropdown), so no option is marked. --}}
                                <option value="{{ $s->id }}" {{ old('to_shift_id') == $s->id ? 'selected' : '' }} @if(! ($canDecide ?? false) && ($myEmployee?->shift_id ?? null) === $s->id) disabled @endif>{{ $s->name }} ({{ \Carbon\Carbon::parse($s->start_time)->format('h:i A') }} – {{ \Carbon\Carbon::parse($s->end_time)->format('h:i A') }})@if(! ($canDecide ?? false) && ($myEmployee?->shift_id ?? null) === $s->id) (current shift)@endif</option>
                            @endforeach
                        </select>
                        <x-input-error id="to_shift_id-error" :messages="$errors->get('to_shift_id')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Choose a shift different from the current one.</p>
                    </div>

                    <div>
                        <label for="effective_from" class="block text-sm font-medium text-slate-700">Effective From *</label>
                        <input type="date" id="effective_from" name="effective_from" value="{{ old('effective_from') }}" min="{{ \Carbon\Carbon::today()->toDateString() }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('effective_from') aria-invalid="true" aria-describedby="effective_from-error" @enderror>
                        <x-input-error id="effective_from-error" :messages="$errors->get('effective_from')" class="mt-1 w-full" />
                        <p class="mt-1 text-xs text-slate-600">Today applies once approved; a future date applies on that day.</p>
                    </div>

                    <div>
                        <label for="reason" class="block text-sm font-medium text-slate-700">Reason *</label>
                        <textarea id="reason" name="reason" rows="3" required placeholder="e.g. University transport timings changed - I need the morning shift from next month." class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('reason') aria-invalid="true" aria-describedby="reason-error" @enderror>{{ old('reason') }}</textarea>
                        <x-input-error id="reason-error" :messages="$errors->get('reason')" class="mt-1 w-full" />
                    </div>

                    <div class="flex gap-3">
                        <button type="submit" @if(! ($canDecide ?? false) && ! $myEmployee) disabled title="Please ask an admin to link your account first" 
                        @endif class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 
                        @if(! ($canDecide ?? false) && ! $myEmployee) opacity-50 cursor-not-allowed hover:bg-sky-800 
                        @endif">Submit Request</button>
                        <a href="{{ route('shift-changes.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
