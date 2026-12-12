{{--
    security-roster/index.blade.php - guard-admin dashboard (Haroon,
    voice call 2026-12-06, consolidated scope).

    Sections (guard-admin toggle kar sakta hai, pasand server par
    save hoti hai - users.roster_preferences):
      duty   - On Duty / Off Duty ID-card tiles (top)
      info   - Today at a Glance extras
      roster - week grid (Mon-Sun, effective shift per day)
      assign - per-guard assignment forms (guard-admin only)
    Regular guard sirf apni row + apna duty card dekhta hai.

    ONE DIRECTIVE PER LINE - kabhi do directives ek line par nahi
    (dashboard 500 ka sabak). Saara hisaab controller mein hai;
    ye file sirf dikhati hai, koi duty status nahi banati.
--}}

<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Security Roster
        </h1>
        <p class="mt-1 text-sm text-slate-600">Guards' week-by-week duty. Day / Night rotation, one week each.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if (!$securityDepartment)
                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                    <h3 class="text-lg font-semibold text-slate-900">Security department not set up yet</h3>
                    <p class="mt-1 text-sm text-slate-600">No Security department exists yet. <a href="{{ route('departments.create') }}" class="text-sky-700 underline rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">Create the Security department</a> first.</p>
                </div>
            @else
                @if ($ownOnly)
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm text-slate-600">You see only your own duty below. To ask for a different shift, send a shift change request.</p>
                        <a href="{{ route('shift-changes.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Request shift change</a>
                    </div>
                @endif
                @if ($noLinkedEmployee)
                    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                        <p class="text-sm text-slate-600">Not linked to an employee record yet. Ask an admin to link it.</p>
                    </div>
                @endif
                @if ($canManage)
                    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                        <h3 class="text-lg font-semibold text-slate-900">Dashboard sections</h3>
                        <p class="mt-1 text-sm text-slate-600">Tick the sections to show, then Save. Saved for your login only.</p>
                        <form method="POST" action="{{ route('security-roster.preferences') }}" class="mt-3">
                            @csrf
                            <div class="flex flex-wrap gap-4">
                                <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                                    <input type="checkbox" name="sections[]" value="duty" {{ in_array('duty', $visibleSections) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                                    <span class="ml-1 text-sm text-slate-700">On / Off Duty</span>
                                </label>
                                <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                                    <input type="checkbox" name="sections[]" value="info" {{ in_array('info', $visibleSections) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                                    <span class="ml-1 text-sm text-slate-700">Today at a Glance</span>
                                </label>
                                <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                                    <input type="checkbox" name="sections[]" value="roster" {{ in_array('roster', $visibleSections) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                                    <span class="ml-1 text-sm text-slate-700">Week Roster</span>
                                </label>
                                <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                                    <input type="checkbox" name="sections[]" value="assign" {{ in_array('assign', $visibleSections) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                                    <span class="ml-1 text-sm text-slate-700">Assign Duties</span>
                                </label>
                            </div>
                            <x-primary-button class="mt-3">Save sections</x-primary-button>
                        </form>
                    </div>
                @endif
                @if (empty($visibleSections))
                    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                        @if ($canManage)
                        <p class="text-sm text-slate-600">All sections are hidden - tick the options above and save to show them again.</p>
                        @else
                        <p class="text-sm text-slate-600">All sections are hidden - ask your Security Head to show the sections again.</p>
                        @endif
                    </div>
                @endif
                @if (in_array('duty', $visibleSections))
                    <div class="space-y-6">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">On Duty ({{ count($dutyOn) }})</h3>
                            <p class="mt-1 text-xs text-slate-600">Today, {{ $today->format('D, d M Y') }} · as of {{ \Carbon\Carbon::now()->format('h:i A') }}</p>
                            <p class="mt-1 text-xs text-slate-600">Duty status is from today&rsquo;s punches and today&rsquo;s schedule - no punch, no on-duty.</p>
                            @if (count($dutyOn) === 0)
                                <p class="mt-3 text-sm italic text-slate-600">No guards on duty right now.</p>
                            @endif
                            <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
                                @foreach ($dutyOn as $tile)
                                    <div class="flex items-start gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                                        <x-profile-photo :photo="$tile['employee']->photoUrl()" :name="$tile['employee']->name" size="h-12 w-12" />
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-semibold text-slate-900">{{ $tile['employee']->name }}</p>
                                            <p class="text-xs text-slate-600">ID {{ $tile['employee']->employee_id }}</p>
                                            <p class="mt-1">
                                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">{{ $tile['reason'] }}</span>
                                            </p>
                                            <p class="mt-1 text-xs text-slate-600">{{ $tile['duty_label'] }}</p>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">Off Duty ({{ count($dutyOff) }})</h3>
                            @if (count($dutyOff) === 0)
                                <p class="mt-3 text-sm italic text-slate-600">No guards off duty.</p>
                            @endif
                            <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
                                @foreach ($dutyOff as $tile)
                                    <div class="flex items-start gap-3 rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                                        <x-profile-photo :photo="$tile['employee']->photoUrl()" :name="$tile['employee']->name" size="h-12 w-12" />
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-semibold text-slate-900">{{ $tile['employee']->name }}</p>
                                            <p class="text-xs text-slate-600">ID {{ $tile['employee']->employee_id }}</p>
                                            <p class="mt-1">
                                                <span class="inline-flex items-center rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-500/10">{{ $tile['reason'] }}</span>
                                            </p>
                                            <p class="mt-1 text-xs text-slate-600">{{ $tile['duty_label'] }}</p>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif
                @if (in_array('info', $visibleSections))
                    @if (!$ownOnly)
                        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                            <h3 class="text-lg font-semibold text-slate-900">Today at a Glance</h3>
                            <p class="mt-1 text-xs text-slate-600">Today, {{ $today->format('D, d M Y') }} · as of {{ \Carbon\Carbon::now()->format('h:i A') }}</p>
                            <div class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-3">
                                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <p class="text-2xl font-bold text-slate-900">{{ $info['onCount'] }}</p>
                                    <p class="text-xs text-slate-600">On duty today</p>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <p class="text-2xl font-bold text-slate-900">{{ $info['offCount'] }}</p>
                                    <p class="text-xs text-slate-600">Off duty today</p>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <p class="text-2xl font-bold text-slate-900">{{ $info['dayCount'] }}</p>
                                    <p class="text-xs text-slate-600">On Day shift today</p>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <p class="text-2xl font-bold text-slate-900">{{ $info['nightCount'] }}</p>
                                    <p class="text-xs text-slate-600">On Night shift today</p>
                                </div>
                            </div>
                            <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <h4 class="text-sm font-semibold text-slate-900">Duty ends</h4>
                                    @if (count($info['dutyEnds']) === 0)
                                        <p class="mt-1 text-sm italic text-slate-600">Nobody on duty right now.</p>
                                    @endif
                                    <ul class="mt-1 space-y-1">
                                        @foreach ($info['dutyEnds'] as $ending)
                                            <li class="text-sm text-slate-700">{{ $ending['employee']->name }} - {{ $ending['label'] }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                                <div>
                                    <h4 class="text-sm font-semibold text-slate-900">Off today</h4>
                                    @if (count($info['offToday']) === 0)
                                        <p class="mt-1 text-sm italic text-slate-600">Nobody off today.</p>
                                    @endif
                                    <ul class="mt-1 space-y-1">
                                        @foreach ($info['offToday'] as $offGuard)
                                            <li class="text-sm text-slate-700">{{ $offGuard->name }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                                <div>
                                    <h4 class="text-sm font-semibold text-slate-900">Night shift tomorrow</h4>
                                    @if (count($info['nightTomorrow']) === 0)
                                        <p class="mt-1 text-sm italic text-slate-600">No night shift tomorrow.</p>
                                    @endif
                                    <ul class="mt-1 space-y-1">
                                        @foreach ($info['nightTomorrow'] as $night)
                                            <li class="text-sm text-slate-700">{{ $night['employee']->name }} - {{ \Carbon\Carbon::createFromFormat('H:i', $night['shift']->start_time)->format('g:i A') }} – {{ \Carbon\Carbon::createFromFormat('H:i', $night['shift']->end_time)->format('g:i A') }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                                <div>
                                    <h4 class="text-sm font-semibold text-slate-900">Late / missing punch</h4>
                                    @if (count($info['late']) === 0)
                                        @if (count($info['missing']) === 0)
                                            @if (count($info['missingCheckout']) === 0)
                                                <p class="mt-1 text-sm italic text-slate-600">No late or missing punches today.</p>
                                            @endif
                                        @endif
                                    @endif
                                    <ul class="mt-1 space-y-1">
                                        @foreach ($info['late'] as $late)
                                            <li class="text-sm font-semibold text-amber-700">{{ $late['employee']->name }} - {{ $late['detail'] }}</li>
                                        @endforeach
                                    </ul>
                                    <ul class="mt-1 space-y-1">
                                        @foreach ($info['missing'] as $missing)
                                            <li class="text-sm font-semibold text-amber-700">{{ $missing['employee']->name }} - {{ $missing['detail'] }}</li>
                                        @endforeach
                                    </ul>
                                    <ul class="mt-1 space-y-1">
                                        @foreach ($info['missingCheckout'] as $missingOut)
                                            <li class="text-sm font-semibold text-amber-700">{{ $missingOut['employee']->name }} - {{ $missingOut['detail'] }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>
                    @endif
                @endif
                @if (in_array('roster', $visibleSections))
                    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <h3 class="text-lg font-semibold text-slate-900">Week Roster</h3>
                            <div class="flex flex-wrap items-center gap-2 text-sm">
                                <a href="{{ route('security-roster.index', ['week' => $prevWeek->toDateString()]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">&larr; Previous week</a>
                                <a href="{{ route('security-roster.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">This week</a>
                                <a href="{{ route('security-roster.index', ['week' => $nextWeek->toDateString()]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Next week &rarr;</a>
                                <form method="GET" action="{{ route('security-roster.index') }}" class="flex items-center gap-1">
                                    <label for="week" class="sr-only">Jump to week</label>
                                    <input id="week" type="date" name="week" value="{{ $weekStart->toDateString() }}" class="rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 min-h-11">
                                    <x-primary-button>Filter</x-primary-button>
                                </form>
                                @if(request()->filled('week'))
                                    <a href="{{ route('security-roster.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                                @endif
                            </div>
                        </div>
                        <p class="mt-1 text-sm text-slate-600">Week of {{ $weekStart->format('D, d M Y') }} – {{ $weekEnd->format('D, d M Y') }}</p>
                        @if ($guards->isEmpty())
                            <p class="mt-3 text-sm italic text-slate-600">No guards in the Security department yet.</p>
                        @endif
                        @if (!$guards->isEmpty())
                                                        {{-- Phone par guard + 7 din wali table side-scroll karti
                                 thi, is liye phone par har guard ka card hai (din
                                 upar se neeche) aur table sirf md se upar hai.
                                 Dono ek hi $roster se bante hain, koi din phone
                                 par ghayab nahi hota. --}}
                            <div class="mt-4 space-y-3 md:hidden">
                                @foreach ($guards as $guard)
                                    <div class="rounded-lg border border-slate-200 p-4">
                                        <div class="flex items-center gap-2">
                                            <x-profile-photo :photo="$guard->photoUrl()" :name="$guard->name" size="h-9 w-9" />
                                            <div class="min-w-0">
                                                <p class="font-semibold text-slate-900">{{ $guard->name }}</p>
                                                <p class="text-xs text-slate-600">ID {{ $guard->employee_id }}</p>
                                            </div>
                                        </div>
                                        <ul class="mt-3 divide-y divide-slate-100 text-sm">
                                            @foreach ($weekDays as $day)
                                                @php
                                                    $cell = $roster[$guard->id][$day->toDateString()];
                                                @endphp
                                                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                                                    <span class="font-semibold text-slate-700">{{ $day->format('D d M') }}</span>
                                                    @if ($cell['kind'] === 'working')
                                                        @if ($cell['shift'])
                                                            @php
                                                                $rosterStart = \Carbon\Carbon::createFromFormat('H:i', $cell['shift']->start_time);
                                                                $rosterEnd = \Carbon\Carbon::createFromFormat('H:i', $cell['shift']->end_time);
                                                                $rosterFmt = ($rosterStart->minute === 0 && $rosterEnd->minute === 0) ? 'g A' : 'g:i A';
                                                                $rosterTime = $rosterStart->format($rosterFmt) . ' - ' . $rosterEnd->format($rosterFmt);
                                                            @endphp
                                                            <span class="text-slate-900">{{ $rosterTime }} &middot; {{ $cell['shift']->is_night_shift ? 'Night' : 'Day' }}</span>
                                                        @else
                                                            <span class="text-slate-600">No shift</span>
                                                        @endif
                                                    @endif
                                                    @if ($cell['kind'] === 'off')
                                                        <span class="text-slate-600">Off</span>
                                                    @endif
                                                    @if ($cell['kind'] === 'holiday')
                                                        <span class="text-slate-600">Holiday</span>
                                                    @endif
                                                    @if ($cell['kind'] === 'before_joining')
                                                        <span class="text-slate-600">Not joined yet</span>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endforeach
                            </div>
                            <div class="mt-4 hidden overflow-x-auto md:block">

                                <table class="w-full divide-y divide-slate-100 text-sm">
                                    <thead class="bg-slate-50">
                                        <tr>
                                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Guard</th>
                                            @foreach ($weekDays as $day)
                                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">{{ $day->format('D') }}<br><span class="font-normal normal-case">{{ $day->format('d M') }}</span></th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach ($guards as $guard)
                                            <tr>
                                                <td class="px-4 py-3">
                                                    <div class="flex items-center gap-2">
                                                        <x-profile-photo :photo="$guard->photoUrl()" :name="$guard->name" size="h-9 w-9" />
                                                        <div class="min-w-0">
                                                            <p class="truncate font-semibold text-slate-900">{{ $guard->name }}</p>
                                                            <p class="text-xs text-slate-600">ID {{ $guard->employee_id }}</p>
                                                        </div>
                                                    </div>
                                                </td>
                                                @foreach ($weekDays as $day)
                                                    @php
                                                        $cell = $roster[$guard->id][$day->toDateString()];
                                                    @endphp
                                                    <td class="px-4 py-3 align-top">
                                                        @if ($cell['kind'] === 'working')
                                                            @if ($cell['shift'])
                                                                @php
                                                                    // Waqt chhota dikhana hai taake saat din ek screen par fit hon; ye sirf dikhawa hai, shift ka waqt nahi badalta. Minute ho to poora waqt dikhana.
                                                                    $rosterStart = \Carbon\Carbon::createFromFormat('H:i', $cell['shift']->start_time);
                                                                    $rosterEnd = \Carbon\Carbon::createFromFormat('H:i', $cell['shift']->end_time);
                                                                    $rosterFmt = ($rosterStart->minute === 0 && $rosterEnd->minute === 0) ? 'g A' : 'g:i A';
                                                                    $rosterTime = $rosterStart->format($rosterFmt) . ' - ' . $rosterEnd->format($rosterFmt);
                                                                @endphp
                                                                <p class="font-semibold text-slate-900">{{ $rosterTime }}</p>
                                                                @if ($cell['shift']->is_night_shift)
                                                                    <span class="mt-1 inline-flex items-center rounded-full bg-slate-800 px-2 py-0.5 text-xs font-semibold text-white">Night</span>
                                                                @else
                                                                    <span class="mt-1 inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Day</span>
                                                                @endif
                                                            @else
                                                                <p class="text-slate-600">No shift</p>
                                                            @endif
                                                        @endif
                                                        @if ($cell['kind'] === 'off')
                                                            <p class="text-slate-600">Off</p>
                                                        @endif
                                                        @if ($cell['kind'] === 'holiday')
                                                            <p class="text-slate-600">Holiday</p>
                                                        @endif
                                                        @if ($cell['kind'] === 'before_joining')
                                                            <p class="text-slate-600">Not joined yet</p>
                                                        @endif
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endif
                @if (in_array('assign', $visibleSections))
                    @if ($canManage)
                        <div class="space-y-4">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                <h3 class="text-lg font-semibold text-slate-900">Assign Duties</h3>
                                @can('manage-shifts')
                                    <a href="{{ route('shifts.index') }}" class="text-sm font-semibold text-sky-700 hover:text-sky-800">Manage shift definitions &rarr;</a>
                                @else
                                    <span class="text-sm text-slate-500"><a href="{{ route('shifts.index') }}" class="font-semibold text-sky-700 hover:text-sky-800">Manage shift definitions &rarr;</a> (admin only)</span>
                                @endcan
                            </div>
                            <p class="text-sm text-slate-600">Changes show here immediately. The alternate shift takes over every second week.</p>
                            @foreach ($guards as $guard)
                                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                                    <div class="flex items-center gap-2">
                                        <x-profile-photo :photo="$guard->photoUrl()" :name="$guard->name" size="h-10 w-10" />
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-slate-900">{{ $guard->name }}</p>
                                            <p class="text-xs text-slate-600">ID {{ $guard->employee_id }} &middot; Base: {{ $guard->shift?->name ?? 'Not set' }} &middot; Alternate: {{ $guard->alternateShift?->name ?? 'Not set' }} &middot; Week A starts: {{ $guard->rotation_anchor_date ? $guard->rotation_anchor_date->format('D, d M Y') : 'Not set' }}</p>
                                        </div>
                                    </div>
                                    <form method="POST" action="{{ route('security-roster.update', $guard) }}" class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="week" value="{{ $weekStart->toDateString() }}">
                                        <div>
                                            <label for="shift_id_{{ $guard->id }}" class="block text-sm font-medium text-slate-700">Base shift (Week A)</label>
                                            <select id="shift_id_{{ $guard->id }}" name="shift_id" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('shift_id') aria-invalid="true" aria-describedby="shift_id_{{ $guard->id }}-error" @enderror>
                                                <option value="">No shift</option>
                                                @foreach ($shifts as $shift)
                                                    <option value="{{ $shift->id }}" {{ (int) $guard->shift_id === (int) $shift->id ? 'selected' : '' }}>{{ $shift->name }} ({{ $shift->start_time }} – {{ $shift->end_time }})</option>
                                                @endforeach
                                            </select>
                                            <x-input-error id="shift_id_{{ $guard->id }}-error" :messages="$errors->get('shift_id')" class="mt-1 w-full" />
                                        </div>
                                        <div>
                                            <label for="alternate_shift_id_{{ $guard->id }}" class="block text-sm font-medium text-slate-700">Alternate shift (Week B)</label>
                                            <select id="alternate_shift_id_{{ $guard->id }}" name="alternate_shift_id" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('alternate_shift_id') aria-invalid="true" aria-describedby="alternate_shift_id_{{ $guard->id }}-error" @enderror>
                                                <option value="">No alternate - same shift every week</option>
                                                @foreach ($shifts as $shift)
                                                    <option value="{{ $shift->id }}" {{ (int) $guard->alternate_shift_id === (int) $shift->id ? 'selected' : '' }}>{{ $shift->name }} ({{ $shift->start_time }} – {{ $shift->end_time }})</option>
                                                @endforeach
                                            </select>
                                            <x-input-error id="alternate_shift_id_{{ $guard->id }}-error" :messages="$errors->get('alternate_shift_id')" class="mt-1 w-full" />
                                        </div>
                                        <div>
                                            <label for="rotation_anchor_date_{{ $guard->id }}" class="block text-sm font-medium text-slate-700">Week A starts (Monday)</label>
                                            <input id="rotation_anchor_date_{{ $guard->id }}" type="date" name="rotation_anchor_date" value="{{ $guard->rotation_anchor_date ? $guard->rotation_anchor_date->toDateString() : '' }}" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('rotation_anchor_date') aria-invalid="true" aria-describedby="rotation_anchor_date_{{ $guard->id }}-error" @enderror>
                                            <x-input-error id="rotation_anchor_date_{{ $guard->id }}-error" :messages="$errors->get('rotation_anchor_date')" class="mt-1 w-full" />
                                            <p class="mt-1 text-xs text-slate-600">The Monday of the guard&rsquo;s Week A. Leave empty for no rotation.</p>
                                        </div>
                                        <div>
                                            <label for="off_days_mode_{{ $guard->id }}" class="block text-sm font-medium text-slate-700">Weekly Off Days</label>
                                            <select id="off_days_mode_{{ $guard->id }}" name="off_days_mode" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('off_days_mode') aria-invalid="true" aria-describedby="off_days_mode_{{ $guard->id }}-error" @enderror>
                                                <option value="default" {{ $offModes[$guard->id] === 'default' ? 'selected' : '' }}>Default - Saturday + Sunday off</option>
                                                <option value="custom" {{ $offModes[$guard->id] === 'custom' ? 'selected' : '' }}>Custom days (choose below)</option>
                                                <option value="none" {{ $offModes[$guard->id] === 'none' ? 'selected' : '' }}>No weekly off - 7 days working</option>
                                            </select>
                                            <x-input-error id="off_days_mode_{{ $guard->id }}-error" :messages="$errors->get('off_days_mode')" class="mt-1 w-full" />
                                            <div class="off-days-checkboxes mt-2 flex flex-wrap gap-3">
                                                @foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $dayNum => $dayName)
                                                    <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                                                        <input type="checkbox" name="off_days[]" value="{{ $dayNum }}" {{ in_array($dayNum, array_map('intval', (array) ($guard->off_days ?? [6, 7]))) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                                                        <span class="ml-1 text-sm text-slate-700">{{ $dayName }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="sm:col-span-2">
                                            <x-primary-button>Save assignment</x-primary-button>
                                        </div>
                                    </form>
                                </div>
                            @endforeach
                            <script nonce="{{ $cspNonce ?? '' }}">
                                (function () {
                                    document.querySelectorAll('select[id^="off_days_mode_"]').forEach(function (mode) {
                                        var wrap = mode.closest('div').querySelector('.off-days-checkboxes');
                                        if (!wrap) return;
                                        function sync() {
                                            var custom = mode.value === 'custom';
                                            wrap.querySelectorAll('input[type="checkbox"]').forEach(function (box) { box.disabled = !custom; });
                                            wrap.classList.toggle('opacity-50', !custom);
                                        }
                                        mode.addEventListener('change', sync);
                                        sync();
                                    });
                                })();
                            </script>
                        </div>
                    @endif
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
