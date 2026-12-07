<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Edit Shift - {{ $shift->name }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">Change working hours, grace, auto check-out or the weekly schedule.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('shifts.update', $shift) }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <p class="text-xs text-slate-600">* Required</p>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name *</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $shift->name) }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="start_time" class="block text-sm font-medium text-slate-700">Start Time *</label>
                        <input id="start_time" type="time" name="start_time" value="{{ old('start_time', $shift->start_time ? \Carbon\Carbon::parse($shift->start_time)->format('H:i') : '09:00') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="late_time" class="block text-sm font-medium text-slate-700">Late After *</label>
                        <input id="late_time" type="time" name="late_time" value="{{ old('late_time', $shift->late_time ? \Carbon\Carbon::parse($shift->late_time)->format('H:i') : '10:00') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="min_exit_time" class="block text-sm font-medium text-slate-700">Minimum Exit Time *</label>
                        <input id="min_exit_time" type="time" name="min_exit_time" value="{{ old('min_exit_time', $shift->min_exit_time ? \Carbon\Carbon::parse($shift->min_exit_time)->format('H:i') : '14:00') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <label for="end_time" class="block text-sm font-medium text-slate-700">End Time *</label>
                        <input id="end_time" type="time" name="end_time" value="{{ old('end_time', $shift->end_time ? \Carbon\Carbon::parse($shift->end_time)->format('H:i') : '17:00') }}" required class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                    </div>

                    <div>
                        <p class="text-xs text-slate-600">Times must order: start &lt; late &lt; end and start &lt; minimum exit &le; end. A night shift may end after midnight (end before start); late must still be after start.</p>
                    </div>

                    <div>
                        <label for="grace_minutes" class="block text-sm font-medium text-slate-700">Grace Minutes</label>
                        <input id="grace_minutes" type="number" name="grace_minutes" min="0" max="180" value="{{ old('grace_minutes', $shift->grace_minutes ?? 0) }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">Minutes after Late After before an arrival counts as late.</p>
                    </div>

                    <div>
                        <label class="inline-flex items-center">
                            <input type="hidden" name="is_night_shift" value="0">
                            <input type="checkbox" name="is_night_shift" value="1" {{ old('is_night_shift', $shift->is_night_shift) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm text-slate-700">Night Shift</span>
                        </label>
                        <p class="mt-1 text-xs text-slate-600">Tick for night shifts - End Time may then be after midnight.</p>
                    </div>

                    {{-- Auto check-out (Haroon, 2026-12-04): per-shift opt-in.
                         The global switch (Auto Check-Out Settings) must ALSO
                         be ON - this shift alone cannot turn it on. Leave
                         the grace empty to use the global grace. --}}
                    <div class="border-t border-slate-200 pt-4">
                        <h3 class="text-lg font-semibold text-slate-900">Auto check-out</h3>
                        <label class="inline-flex items-center mt-3">
                            <input type="hidden" name="auto_checkout_enabled" value="0">
                            <input type="checkbox" name="auto_checkout_enabled" value="1" {{ old('auto_checkout_enabled', $shift->auto_checkout_enabled) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                            <span class="ml-2 text-sm font-medium text-slate-700">Auto check-out for this shift</span>
                        </label>
                        <p class="mt-1 text-xs text-slate-600">Employees who checked in but never checked out are checked out automatically at shift end (+ grace). The check-out is marked "Auto check-out", never a biometric punch.</p>
                    </div>

                    <div>
                        <label for="auto_checkout_grace_minutes" class="block text-sm font-medium text-slate-700">Auto check-out grace (minutes)</label>
                        <input id="auto_checkout_grace_minutes" type="number" name="auto_checkout_grace_minutes" min="0" max="180" value="{{ old('auto_checkout_grace_minutes', $shift->auto_checkout_grace_minutes) }}" placeholder="Use global grace" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">Empty = use the global grace from Auto Check-Out Settings (0 = at shift end itself).</p>
                    </div>

                    {{-- Schedule (2026-12-05): weekly off days + pattern.
                         Teen haalatein: NULL = default (Sat+Sun),
                         [] = 7 din kaam, list = custom din. Rotating
                         par cycle se off din nikalta hai. --}}
                    @php
                        $offDaysMode = old('off_days_mode', $shift->off_days === null ? 'default' : (count($shift->off_days) === 0 ? 'none' : 'custom'));
                        $savedOffDays = is_array($shift->off_days) ? array_map('intval', $shift->off_days) : [6, 7];
                        $savedPositions = is_array($shift->rotation_off_positions) ? array_map('intval', $shift->rotation_off_positions) : [];
                    @endphp
                    <div class="border-t border-slate-200 pt-4">
                        <h3 class="text-lg font-semibold text-slate-900">Schedule</h3>
                        <label for="off_days_mode" class="mt-3 block text-sm font-medium text-slate-700">Weekly Off Days</label>
                        <select id="off_days_mode" name="off_days_mode" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            <option value="default" {{ $offDaysMode == 'default' ? 'selected' : '' }}>Default - Saturday + Sunday off</option>
                            <option value="custom" {{ $offDaysMode == 'custom' ? 'selected' : '' }}>Custom days (choose below)</option>
                            <option value="none" {{ $offDaysMode == 'none' ? 'selected' : '' }}>No weekly off - 7 days working</option>
                        </select>
                        <p class="mt-1 text-xs text-slate-600">Default = Saturday + Sunday off. Custom = choose the days below. No weekly off = a shift that works all 7 days of the week, like Security.</p>
                        <div id="off-days-checkboxes" class="mt-2 flex flex-wrap gap-3">
                            @foreach([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $dayNum => $dayName)
                            <label class="inline-flex items-center">
                                <input type="checkbox" name="off_days[]" value="{{ $dayNum }}" {{ in_array($dayNum, array_map('intval', (array) old('off_days', $savedOffDays))) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                                <span class="ml-1 text-sm text-slate-700">{{ $dayName }}</span>
                            </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="border-t border-slate-200 pt-4">
                        <label for="pattern_type" class="block text-sm font-medium text-slate-700">Schedule Pattern</label>
                        <select id="pattern_type" name="pattern_type" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                            <option value="weekly" {{ old('pattern_type', $shift->pattern_type ?? 'weekly') == 'weekly' ? 'selected' : '' }}>Weekly - same off days every week</option>
                            <option value="rotating" {{ old('pattern_type', $shift->pattern_type ?? 'weekly') == 'rotating' ? 'selected' : '' }}>Rotating - off days repeat in a cycle</option>
                        </select>
                        <p class="mt-1 text-xs text-slate-600">Weekly = the same off days every week. Rotating = off days change with the cycle (for example, a 6-day cycle with the last 2 days off).</p>
                    </div>

                    <div>
                        <label for="rotation_cycle_days" class="block text-sm font-medium text-slate-700">Rotation Cycle (days)</label>
                        <input id="rotation_cycle_days" type="number" name="rotation_cycle_days" min="2" max="31" value="{{ old('rotation_cycle_days', $shift->rotation_cycle_days) }}" placeholder="e.g. 6" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">Required for a rotating pattern - how many days the cycle lasts (2–31). Leave empty for a weekly pattern.</p>
                    </div>

                    <div>
                        <label for="rotation_anchor_date" class="block text-sm font-medium text-slate-700">Rotation Anchor Date</label>
                        <input id="rotation_anchor_date" type="date" name="rotation_anchor_date" value="{{ old('rotation_anchor_date', $shift->rotation_anchor_date ? \Carbon\Carbon::parse($shift->rotation_anchor_date)->format('Y-m-d') : '') }}" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-lg shadow-sm">
                        <p class="mt-1 text-xs text-slate-600">Required for a rotating pattern - the cycle starts on this day (day 1). Leave empty for a weekly pattern.</p>
                    </div>

                    <div id="rotation-positions">
                        <span class="block text-sm font-medium text-slate-700">Rotation Off Positions</span>
                        <div class="mt-2 flex flex-wrap gap-3">
                            @for($pos = 1; $pos <= 31; $pos++)
                            <label class="inline-flex items-center">
                                <input type="checkbox" name="rotation_off_positions[]" value="{{ $pos }}" {{ in_array($pos, array_map('intval', (array) old('rotation_off_positions', $savedPositions))) ? 'checked' : '' }} class="rounded border-slate-300 text-sky-700 shadow-sm focus:ring-sky-500">
                                <span class="ml-1 text-sm text-slate-700">{{ $pos }}</span>
                            </label>
                            @endfor
                        </div>
                        <p class="mt-1 text-xs text-slate-600">Which days of the cycle are off - 1 = the anchor date. For example, a 6-day cycle with days 5 and 6 off = 4 working days, 2 days off. Leave empty for a weekly pattern.</p>
                    </div>
                    {{-- Din sirf "Custom" mode par chune ja sakte hain; cycle wali positions sirf Rotating pattern par dikhti hain. Sirf dikhawa hai - save hone wali values server par bhi validate hoti hain. --}}
                    <script>
                        (function () {
                            var mode = document.getElementById('off_days_mode');
                            var daysWrap = document.getElementById('off-days-checkboxes');
                            var pattern = document.getElementById('pattern_type');
                            var positions = document.getElementById('rotation-positions');
                            function sync() {
                                var custom = mode.value === 'custom';
                                daysWrap.querySelectorAll('input[type="checkbox"]').forEach(function (box) { box.disabled = !custom; });
                                daysWrap.classList.toggle('opacity-50', !custom);
                                positions.classList.toggle('hidden', pattern.value !== 'rotating');
                            }
                            mode.addEventListener('change', sync);
                            pattern.addEventListener('change', sync);
                            sync();
                        })();
                    </script>

                    <div class="flex gap-3">
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Update Shift</button>
                        <a href="{{ route('shifts.index') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 self-center">Cancel</a>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
