{{--
    employees/show.blade.php - read-only record (Haroon, 2026-12-03).
    Graphic v13 (2026-12-06, My Record polish bundle): no name /
    email header anywhere on this page - the "Employee Record -
    {name}" h2 is now plain "Employee Record", the name line in the
    photo panel and the Email tile are gone (name/email live ONLY in
    the nav profile-picture dropdown, desktop + mobile); the Role
    tile shows only to admin / super_admin / hr / it viewers. Polish
    is subtle only: info tiles roomier (rounded-xl, px-4 py-3), photo
    in a soft white halo, leave progress bars slightly taller,
    Today/Month tiles rounded-xl to match. No field, label, value,
    button or behaviour changed.
    Graphic v12 (2026-12-05, Senior Graphic Team): Information card
    refinements - photo 112px -> 128px, panel self-start (no stretched
    empty panel beside a taller grid), grid 3-col from lg (was xl, so
    1024-1280px no longer showed a 2-col orphan row), Email tile spans
    full width at the 2-col breakpoint (longest value, and 8x1+2 = 10
    cells = 5 even rows), name text-lg, Inactive pill gains the same
    dot as Active. Same treatment applied to dashboard-employee.
    Graphic v11.2 (2026-12-04, Haroon: look MORE): the v11 Information
    standard now covers the whole page - Leave Balance is the 3-tile
    v10 set (progress bar + approved + % remaining) instead of 6 flat
    tiles; My Today / My Month stats are boxed tiles (was unboxed
    plain numbers), My Today Status is a pill; all section headings
    text-lg; every table pill has its ring; Auto check-out is text-xs
    (was 11px); Weekly search is full-width on mobile; the three bare
    one-line empty rows are now the unified icon-circle empty states
    with CTAs; Recent Punches In/Out are pills, not plain text.
    Two uses, same page: (1) a Department Manager / HR opening another
    employee - they may VIEW, never edit; (2) an employee opening their
    OWN record via "My Record". No form, no submit, no edit/delete
    actions on this page - a plain Employee NEVER reaches the edit form
    (the Edit button renders only when the controller's canEditEmployee()
    allows it, and edit/update still 403 via authorizeEmployeeEdit()).
    ALMS sections (Haroon, 2026-12-04 - reference only, NOT copied):
    Information card, Leave Balance cards, last-check-out note and a
    Weekly Report table, in FAST NUCES premium style. The attendance
    sections render ONLY for the owner ($isOwner) - nobody else's data.
    Round 6: this read-only page is the landing page for EVERY role
    (Admin/HR/IT/DM included); editing is only via the Edit button
    above, for viewers the controller allows to edit.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">Employee Record</h1>
                @if($isOwner)
                @if($canEdit ?? false)
                <p class="mt-1 text-sm text-slate-600">Your record - read-only here. You can edit it with the Edit button.</p>
                @else
                <p class="mt-1 text-sm text-slate-600">Your record - read-only here; ask an admin to change it.</p>
                @endif
                @else
                {{-- Master Report 8 P2: the old copy said "Only an admin
                     can edit this record" - false: HR and IT can edit
                     any record, and a Department Manager can edit
                     records of their own department (see
                     EmployeeController::canEditEmployee()). --}}
                <p class="mt-1 text-sm text-slate-600">Read-only. Admin, HR, IT, or the Department Manager can edit it.</p>
                @endif
            </div>
            @can('view-department-employees')
            <a href="{{ route('employees.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">&larr; Back to Employees</a>
            @else
            <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">&larr; Back to Dashboard</a>
            @endcan
            {{-- Round 6 P1: the edit form is reached ONLY from here - an
                 explicit Edit button, shown only where the viewer is
                 allowed to edit (canEdit from the controller). show()
                 itself never redirects to the edit form any more. --}}
            @if($canEdit ?? false)
            <a href="{{ route('employees.edit', $employee) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Edit</a>
            @endif
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Information card (ALMS-style, FAST premium) - Graphic
                 v12 (2026-12-05): v11 layout, refined - photo 128px,
                 panel hugs its own content (lg:self-start, no stretched
                 empty panel), 3-col grid from lg, Email tile full-width
                 at the 2-col breakpoint so no orphan row anywhere.
                 Photo panel on the left (photo, name, designation,
                 department, status), the rest as small labelled tiles.
                 Empty fields show a subtle "Not set" instead of a bare
                 dash - no fake data. --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">Information</h3>
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">Read-only</span>
                </div>
                <div class="flex flex-col gap-6 px-6 py-5 lg:flex-row">
                    <div class="shrink-0 rounded-xl bg-slate-50 px-5 py-5 text-center ring-1 ring-inset ring-slate-200 lg:w-56 lg:self-start">
                        <div class="mx-auto w-fit rounded-full bg-white p-1 shadow-sm ring-1 ring-slate-200">
                            <x-profile-photo :photo="$employee->photoUrl()" :name="$employee->name" size="h-32 w-32" />
                        </div>
                        <p class="mt-3 text-sm font-medium {{ $employee->designation ? 'text-slate-700' : 'italic text-slate-500' }}">{{ $employee->designation ?? 'Not set' }}</p>
                        <p class="mt-0.5 text-sm {{ $employee->department ? 'text-slate-600' : 'italic text-slate-500' }}">{{ $employee->department?->name ?? 'Not set' }}</p>
                        <p class="mt-2">@if($employee->is_active)<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30"><span class="mr-1.5 inline-block h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Active</span>
                        @else<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300"><span class="mr-1.5 inline-block h-1.5 w-1.5 rounded-full bg-slate-400"></span>Inactive</span>
                        @endif</p>
                    </div>
                    <dl class="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Employee ID</dt><dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $employee->employee_id }}</dd></div>
                        <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Date of Joining</dt><dd class="mt-0.5 text-sm {{ $employee->joining_date ? 'font-semibold text-slate-900' : 'italic text-slate-500' }}">{{ $employee->joining_date ? $employee->joining_date->format('d M Y') : 'Not set' }}</dd></div>
                        <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Shift</dt><dd class="mt-0.5 text-sm {{ $employee->shift ? 'text-slate-900' : 'italic text-slate-500' }}">{{ $employee->shift?->name ?? 'Not set' }}</dd></div>
                        <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Auto check-out</dt><dd class="mt-0.5 text-sm font-semibold {{ $employee->wantsAutoCheckout() ? 'text-slate-900' : 'text-amber-700' }}">{{ $employee->wantsAutoCheckout() ? 'ON' : 'OFF' }}</dd></div>
                        <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Campus</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $employee->campus }}</dd></div>
                        <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Specialization</dt><dd class="mt-0.5 text-sm {{ $employee->specialization ? 'text-slate-900' : 'italic text-slate-500' }}">{{ $employee->specialization ?? 'Not set' }}</dd></div>
                        <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Date of Birth</dt><dd class="mt-0.5 text-sm {{ $employee->date_of_birth ? 'text-slate-900' : 'italic text-slate-500' }}">{{ $employee->date_of_birth ? $employee->date_of_birth->format('d M Y') : 'Not set' }}</dd></div>
                        <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Category</dt><dd class="mt-0.5 text-sm {{ $employee->category ? 'text-slate-900' : 'italic text-slate-500' }}">{{ $employee->category ? ucfirst(str_replace('_', ' ', $employee->category)) : 'Not set' }}</dd></div>
                        {{-- Biometric consent (Haroon, 2026-12-06 - E1) --}}
                        <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Biometric Consent</dt><dd class="mt-0.5 text-sm font-semibold {{ $employee->hasBiometricConsent() ? 'text-emerald-700' : 'text-amber-700' }}">{{ $employee->hasBiometricConsent() ? 'Given' : 'Not given' }}@if($employee->biometric_consent_at) - {{ $employee->biometric_consent_at->format('d M Y') }}@endif</dd></div>
                        {{-- Role box (Haroon, 2026-12-06): visible ONLY to
                             admin / super_admin / hr / it VIEWERS - the rule
                             is on the viewer, not the record: an employee or
                             Department Head opening even their OWN record
                             never sees it. --}}
                        @if(in_array(auth()->user()->effectiveRole(), ['admin', 'super_admin', 'hr', 'it'], true))
                        <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Role</dt><dd class="mt-0.5 text-sm text-slate-900">{{ ucfirst(str_replace('_', ' ', $employee->role ?? 'employee')) }}</dd></div>
                        @endif
                    </dl>
                </div>
                <p class="border-t border-slate-100 px-6 py-3 text-xs text-slate-600">Read-only - if any detail is wrong, ask an admin or HR to change it.</p>
            </div>

            {{-- Leaver checklist (Haroon, 2026-12-06 - E2): deactivation
                 par khulti hai. Device template manual hai - Admin/HR
                 K40 Pro par delete kar ke tick karta hai. --}}
            @if($employee->leaverChecklist)
            @php $checklist = $employee->leaverChecklist; @endphp
            <div class="overflow-hidden rounded-xl border {{ $checklist->status === 'completed' ? 'border-emerald-200 bg-emerald-50/50' : 'border-amber-200 bg-amber-50/50' }} bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">Leaver Checklist - {{ $checklist->status === 'completed' ? 'Completed' : 'Open' }}</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Employee deactivated. The checklist stays open until the fingerprint template is deleted.</p>
                </div>
                <ul class="space-y-3 px-6 py-4">
                    @foreach(\App\Models\LeaverChecklist::ITEMS as $key => $label)
                    @php $item = $checklist->items[$key] ?? ['done' => false, 'done_by' => null, 'done_at' => null]; @endphp
                    <li class="flex items-start gap-3 text-sm">
                        <span class="mt-0.5 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full {{ $item['done'] ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-500' }}">{{ $item['done'] ? '✓' : '•' }}</span>
                        <span class="flex-1 {{ $item['done'] ? 'text-slate-500 line-through' : 'font-medium text-slate-900' }}">{{ $label }}</span>
                        @if($item['done'] && $item['done_at'])
                        <span class="text-xs text-slate-500">{{ \Carbon\Carbon::parse($item['done_at'])->format('d M Y, h:i A') }}</span>
                        @endif
                        @if(! $item['done'] && $key === 'device_template_deleted' && (auth()->user()->isAdmin() || auth()->user()->isHr()))
                        <form method="POST" action="{{ route('employees.leaver-checklist.update', $employee) }}">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="item" value="device_template_deleted">
                            <input type="hidden" name="done" value="1">
                            <x-primary-button>Template deleted - mark done</x-primary-button>
                        </form>
                        @endif
                    </li>
                    @endforeach
                </ul>
            </div>
            @endif

            @if($isOwner && $myToday && $myMonth)
            {{-- Leave Balance cards (ALMS-style) --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">Leave Balance - {{ \Carbon\Carbon::now()->year }}</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Remaining = entitled minus used (approved leaves).</p>
                </div>
                <div class="grid grid-cols-1 gap-4 px-6 py-5 sm:grid-cols-3">
                    @foreach(['casual' => 'Casual', 'earned' => 'Earned', 'sick' => 'Sick'] as $type => $label)
                        @php
                            $row = $myBalances[$type] ?? null;
                            $entitled = $row ? (float) $row->entitled : (float) (\App\Models\LeaveBalance::DEFAULT_ENTITLEMENT[$type] ?? 0);
                            $approved = $row ? (float) $row->used : 0;
                            $remaining = $row ? (float) $row->remaining() : $entitled;
                            $fmt = fn ($v) => rtrim(rtrim(number_format($v, 1), '0'), '.');
                            $pct = $entitled > 0 ? (int) round($remaining / $entitled * 100) : 0;
                        @endphp
                        <div class="rounded-xl bg-slate-50 px-4 py-4 ring-1 ring-inset ring-slate-200">
                            <div class="flex items-baseline justify-between gap-2">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">{{ $label }} Leaves</p>
                                <p class="text-xs font-semibold text-sky-700">{{ $fmt($approved) }} approved</p>
                            </div>
                            <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $fmt($remaining) }} <span class="text-base font-semibold text-slate-600">left</span></p>
                            <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Remaining {{ $label }} leaves"><div class="h-full rounded-full bg-sky-600" style="width: {{ $pct }}%"></div></div>
                            <p class="mt-2 text-xs text-slate-600">of {{ $fmt($entitled) }} entitled this year &middot; {{ $pct }}% remaining</p>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Last check-out note (ALMS) --}}
            <div class="rounded-xl border border-sky-200 bg-sky-50 px-6 py-4 text-sm text-sky-900">
                <strong>Note:</strong> Last check-out of the day will be considered as today's check-out.
            </div>

            {{-- Weekly Report (ALMS-style) --}}
            @if($myWeek)
            @php $weekOffset = $weekOffset ?? 0; @endphp
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">Weekly Report {{ $myWeek['total_hours'] }} Hours</h3>
                        <p class="mt-0.5 text-sm text-slate-600">{{ $myWeek['label'] }} &middot; Monday to Sunday</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="search" id="weekly-search" placeholder="Search date or status…" aria-label="Search weekly report" class="w-full rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 sm:w-44 min-h-11">
                        {{-- My Record fix (2026-12-04): at the 12-week
                             limit the controller clamps week=-12, so the
                             old link reloaded the SAME week and the
                             click visibly did nothing. Disabled now. --}}
                        @if($weekOffset > -12)
                        <a href="{{ route('employees.show', ['employee' => $employee->id, 'week' => $weekOffset - 1]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">&larr; Previous week</a>
                        @else
                        <span class="inline-flex min-h-11 items-center justify-center rounded-lg bg-slate-100 px-4 py-2.5 text-sm font-semibold text-slate-600 ring-1 ring-inset ring-slate-200 cursor-not-allowed" title="Oldest week shown">&larr; Previous week</span>
                        @endif
                        @if($weekOffset < 0)
                        <a href="{{ route('employees.show', ['employee' => $employee->id, 'week' => $weekOffset + 1]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Next week &rarr;</a>
                        @endif
                        @if($weekOffset !== 0)
                        <a href="{{ route('employees.show', $employee) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">This week</a>
                        @endif
                    </div>
                </div>
                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr class="text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Date</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Check-in</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Check-out</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Summary</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Working Hours</th>
                            </tr>
                        </thead>
                        <tbody id="weekly-body" class="divide-y divide-slate-100">
                            @foreach($myWeek['days'] as $day)
                            <tr class="weekly-row">
                                <td class="px-4 py-3 font-medium text-slate-900">{{ \Carbon\Carbon::parse($day['date'])->format('D, d M Y') }}
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">Out {{ $day['last_out'] ?? '-' }}{{ ($day['gross_hours'] ?? null) !== null ? ' - ' . number_format($day['gross_hours'], 1) . ' h' : '' }}</span>
                                </td>
                                {{-- Rescan 2026-12-08: status badge merged into the time cell - one less column, same info. --}}
                                <td class="px-4 py-3 text-slate-700">{{ $day['first_in'] ?? '-' }}
                                    <span class="mt-1 block">@if($day['check_in_status'] === 'Late')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Late</span>
                                    @elseif($day['check_in_status'] === 'OnTime')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">On Time</span>
                                    @else<span class="text-slate-600">-</span>@endif</span></td>
                                <td class="hidden md:table-cell px-4 py-3 text-slate-700">{{ $day['last_out'] ?? '-' }}@if($day['auto_checkout'] ?? false)
                                 <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Auto check-out</span>@endif
                                    <span class="mt-1 block">@if($day['check_out_status'] === 'Extra Time')<span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Extra Time</span>
                                    @elseif($day['check_out_status'] === 'Early Leave')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Early Leave</span>
                                    @elseif($day['check_out_status'] === 'OnTime')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">On Time</span>
                                    @else<span class="text-slate-600">-</span>@endif</span></td>
                                <td class="px-4 py-3">
                                    @if($day['status'] === 'Present')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Present</span>
                                    @elseif($day['status'] === 'Late')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Late</span>
                                    @elseif($day['status'] === 'Absent')<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Absent</span>
                                    @elseif($day['status'] === 'On leave' || $day['status'] === 'Leave')<span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Leave</span>
                                    @else
                                     <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">{{ $day['status'] }}</span>@endif
                                </td>
                                <td class="hidden md:table-cell px-4 py-3 text-right tabular-nums text-slate-700">@if(($day['gross_hours'] ?? null) !== null){{ number_format($day['gross_hours'], 1) }} h 
                                @else - 
                                @if($day['missing_out'] ?? false)<span class="text-xs font-semibold text-amber-700">missing Out</span>
                                @endif 
                                @endif</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p id="weekly-empty" class="hidden px-6 py-4 text-sm text-slate-600">No day matches your search.</p>
                </div>
                <script nonce="{{ $cspNonce ?? '' }}">
                    (function () {
                        var input = document.getElementById('weekly-search');
                        if (!input) return;
                        input.addEventListener('input', function () {
                            var q = input.value.trim().toLowerCase();
                            var shown = 0;
                            document.querySelectorAll('#weekly-body .weekly-row').forEach(function (row) {
                                var match = !q || row.textContent.toLowerCase().indexOf(q) !== -1;
                                row.style.display = match ? '' : 'none';
                                if (match) shown++;
                            });
                            document.getElementById('weekly-empty').classList.toggle('hidden', shown > 0);
                        });
                    })();
                </script>
            </div>
            @endif

            {{-- My Today --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">My Today - {{ \Carbon\Carbon::today()->format('l, d F Y') }}</h3>
                </div>
                <div class="grid grid-cols-1 gap-3 px-6 py-5 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Status</p>
                        <p class="mt-2">
                            @if($myToday['status'] === 'Late')
                                <span class="inline-flex items-center rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">{{ $myToday['status'] }}</span>
                            @elseif($myToday['status'] === 'Absent')
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">{{ $myToday['status'] }}</span>
                            @elseif($myToday['status'] === 'On leave')
                                <span class="inline-flex items-center rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/30">{{ $myToday['status'] }}</span>
                            @elseif(in_array($myToday['status'], ['Weekend', 'Not yet'], true))
                                <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">{{ $myToday['status'] }}</span>
                            @else
                                <span class="inline-flex items-center rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">{{ $myToday['status'] }}</span>
                            @endif
                        </p>
                    </div>
                    <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">First In</p>
                        <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">{{ $myToday['first_in'] ? \Carbon\Carbon::parse($myToday['first_in'])->format('h:i A') : '-' }}</p>
                    </div>
                    <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Last Out</p>
                        <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">{{ $myToday['last_out'] ? \Carbon\Carbon::parse($myToday['last_out'])->format('h:i A') : '-' }}@if($myToday['last_out_auto'] ?? false)
                         <span class="text-xs font-semibold text-sky-700">Auto check-out</span>@endif</p>
                        @if($myToday['last_out_auto'] ?? false)<p class="mt-1 text-xs text-slate-600">System checked out at shift end - not a biometric punch.</p>
                        @endif
                    </div>
                    <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200">
                        <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Hours (Gross / Effective)</p>
                        {{-- B36: Out punch na ho to "- / 0.0 h" dikhta tha - 0.0 h aisa lagta tha jaise 0 ghante kaam kiya. Ab dono "-" hain jab tak Out punch na ho; neeche "Missing check-out" wali line pehle se hai. --}}
                        <p class="mt-1 text-xl font-bold tracking-tight text-slate-900">@if(($myToday['gross_hours'] ?? null) !== null){{ number_format($myToday['gross_hours'], 1) }} h / {{ number_format($myToday['effective_hours'] ?? 0, 1) }} h
                        @else - / -
                        @endif</p>
                    </div>
                </div>
                @if($myToday['early_out'] || $myToday['missing_out'])
                <p class="border-t border-slate-100 px-6 py-3 text-sm text-amber-700">
                    @if($myToday['early_out']) Early out - left before the minimum exit time. 
                    @endif
                    @if($myToday['missing_out']) Missing check-out - no Out punch recorded yet. 
                    @endif
                </p>
                @endif
            </div>

            {{-- My Month --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">My Month - {{ $myMonth['month_label'] ?? '' }}</h3>
                </div>
                <div class="grid grid-cols-2 gap-3 px-6 py-5 sm:grid-cols-3 lg:grid-cols-7">
                    <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Present</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['present_days'] }}</p><p class="mt-1 text-xs text-slate-600">days this month</p></div>
                    <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Late</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['late_days'] }}</p><p class="mt-1 text-xs text-slate-600">days this month</p></div>
                    <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Leave days</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['leave_days'] }}</p><p class="mt-1 text-xs text-slate-600">approved day(s)</p></div>
                    <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Absent</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['absent_days'] }}</p><p class="mt-1 text-xs text-slate-600">day(s) this month</p></div>
                    <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Early out</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['early_out_days'] }}</p><p class="mt-1 text-xs text-slate-600">day(s) this month</p></div>
                    <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Missing check-out</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['missing_out_days'] }}</p><p class="mt-1 text-xs text-slate-600">check-out(s) missing</p></div>
                    <div class="rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-200"><p class="text-xs font-semibold uppercase tracking-wider text-slate-600">OT hours</p><p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $myMonth['ot_hours'] }}</p><p class="mt-1 text-xs text-slate-600">hours after shift end</p></div>
                </div>
                <div class="overflow-x-auto border-t border-slate-100">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr class="text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Date</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">First In</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Last Out</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Working Hours</th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($myMonth['days'] as $day)
                            <tr>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ \Carbon\Carbon::parse($day['date'])->format('D, d M Y') }}
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">In {{ $day['first_in'] ?? '-' }} - Out {{ $day['last_out'] ?? '-' }}{{ ($day['gross_hours'] ?? null) !== null ? ' - ' . number_format($day['gross_hours'], 1) . ' h' : '' }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    @if($day['status'] === 'Present')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Present</span>
                                    @elseif($day['status'] === 'Late')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Late</span>
                                    @elseif($day['status'] === 'Absent')<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Absent</span>
                                    @elseif($day['status'] === 'On leave')<span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">On leave</span>
                                    @else
                                     <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">{{ $day['status'] }}</span>@endif
                                </td>
                                <td class="hidden md:table-cell px-4 py-3 text-slate-700">{{ $day['first_in'] ?? '-' }}</td>
                                <td class="hidden md:table-cell px-4 py-3 text-slate-700">{{ $day['last_out'] ?? '-' }}@if($day['auto_checkout'] ?? false)
                                 <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Auto check-out</span>@endif</td>
                                {{-- Rescan 2026-12-08: OT merged into Working Hours - one less column, same info. --}}
                                <td class="hidden md:table-cell px-4 py-3 text-right tabular-nums text-slate-700">@if(($day['gross_hours'] ?? null) !== null){{ number_format($day['gross_hours'], 1) }} h
                                @else -
                                @if($day['missing_out'] ?? false)<span class="text-xs font-semibold text-amber-700">missing Out</span>
                                @endif
                                @endif<span class="block text-xs">OT {{ $day['ot_hours'] }} h</span></td>
                                <td class="px-4 py-3 text-right align-top">@if(! \Carbon\Carbon::parse($day['date'])->isFuture())<a href="{{ route('punch-corrections.create', ['date' => $day['date']]) }}" class="inline-flex min-h-6 items-center py-0.5 font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded">Request correction</a>
                                @else - 
                                @endif</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- My Leaves --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">My Leaves</h3>
                    <a href="{{ route('leaves.index') }}" class="text-sm font-semibold text-sky-700 hover:text-sky-800">All leaves &rarr;</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr class="text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Dates</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Decided By</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($myLeaves as $leave)
                            <tr>
                                <td class="px-4 py-3 text-slate-900">{{ ucfirst($leave->type) }}@if($leave->half_day)
                                 <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day</span>@endif
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $leave->from_date->format('d M Y') }} - {{ $leave->to_date->format('d M Y') }}</span>
                                </td>
                                <td class="hidden md:table-cell px-4 py-3 text-slate-700">{{ $leave->from_date->format('d M Y') }} – {{ $leave->to_date->format('d M Y') }}</td>
                                <td class="px-4 py-3">@if($leave->status === 'approved')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Approved</span>
                                @elseif($leave->status === 'rejected')<span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30">Rejected</span>
                                @elseif($leave->status === 'cancelled')<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Cancelled</span>
                                @elseif($leave->status === 'pending')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Pending</span>
                                @else<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">{{ ucfirst($leave->status) }}</span>
                                @endif
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $leave->decidedBy?->name ? 'by ' . $leave->decidedBy->name : '' }}</span>
                                </td>
                                <td class="hidden md:table-cell px-4 py-3 text-slate-700">{{ $leave->decidedBy?->name ?? '-' }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="4" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg>
                                    </span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No leaves yet</p>
                                    <p class="mt-1 text-sm text-slate-600">Apply for leave - your requests will appear here.</p>
                                    <a href="{{ route('leaves.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Apply Leave</a>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- My Recent Punches --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">My Recent Punches</h3>
                    <a href="{{ route('punches.index') }}" class="text-sm font-semibold text-sky-700 hover:text-sky-800">All punches &rarr;</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr class="text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Time</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Type</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Source</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($myPunches as $punch)
                            <tr>
                                <td class="px-4 py-3 text-slate-900">{{ \Carbon\Carbon::parse($punch->punch_time)->format('d M Y, h:i A') }}
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $punch->sourceLabel() }}</span>
                                </td>
                                <td class="px-4 py-3">@if($punch->punch_type === 'in')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">In</span>
                                @else<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Out</span>
                                @endif</td>
                                <td class="hidden md:table-cell px-4 py-3 text-slate-700">{{ $punch->sourceLabel() }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="3" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                    </span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No punches yet</p>
                                    <p class="mt-1 text-sm text-slate-600">Punches from the biometric device will appear here once recorded.</p>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- My Corrections --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">My Correction Requests</h3>
                    <a href="{{ route('punch-corrections.index') }}" class="text-sm font-semibold text-sky-700 hover:text-sky-800">All corrections &rarr;</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr class="text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Date</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Claimed In / Out</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($myCorrections as $correction)
                            <tr>
                                <td class="px-4 py-3 text-slate-900">{{ $correction->date->format('d M Y') }}
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">Claimed {{ $correction->claimed_in ? $correction->claimed_in->format('H:i') : '-' }} / {{ $correction->claimed_out ? $correction->claimed_out->format('H:i') : '-' }}</span>
                                </td>
                                <td class="hidden md:table-cell px-4 py-3 text-slate-700">{{ $correction->claimed_in ? $correction->claimed_in->format('H:i') : '-' }} / {{ $correction->claimed_out ? $correction->claimed_out->format('H:i') : '-' }}</td>
                                <td class="px-4 py-3">@if($correction->status === 'approved')<span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Approved</span>
                                @elseif($correction->status === 'rejected')<span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30">Rejected</span>
                                @elseif($correction->status === 'pending')<span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Pending</span>
                                @else<span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">{{ ucfirst($correction->status) }}</span>
                                @endif</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="3" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0115.75 21H5.25A2.25 2.25 0 013 18.75V8.25A2.25 2.25 0 015.25 6H10" /></svg>
                                    </span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No correction requests yet</p>
                                    <p class="mt-1 text-sm text-slate-600">If a punch is wrong or missing, request a correction - it will appear here.</p>
                                    <a href="{{ route('punch-corrections.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Request Correction</a>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @endif

            {{-- Master Report 7 (Team 3 P1-8): a non-owner (admin/HR
                 viewing someone else) used to see only the Information
                 card with no explanation of where the rest went. The
                 attendance, balance and weekly report are the owner's
                 own record - they live on the Attendance page. Shown
                 for non-owners only (an owner with no punches yet
                 still sees their own sections, not this note). --}}
            @if(! ($isOwner ?? false))
            <div class="rounded-xl border border-slate-200 bg-slate-50 px-6 py-4 text-sm text-slate-700">
                Attendance, leave balance and weekly report for this employee are on the <a href="{{ route('punches.index', ['employee_id' => $employee->employee_id]) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 font-semibold text-sky-700 hover:text-sky-800 underline rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">Attendance page</a> - this page shows their information only.
            </div>
            @endif

        </div>
    </div>
</x-app-layout>
