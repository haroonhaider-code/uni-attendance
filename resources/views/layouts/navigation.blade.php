<nav x-data="{ open: false }" class="sticky top-0 z-40 bg-white/95 border-b border-slate-200 shadow-sm backdrop-blur">
    {{-- Round 5 fix (Technical P2-6): the unread-notifications count was
         queried TWICE per page load (desktop bell + mobile menu) - once
         here, reused by both below. The Schema guard keeps a
         pre-migration install from 500ing. Master Report 8 (Team 3):
         the hasTable check itself also ran 3x per page (here + the
         desktop bell + the mobile link) - $hasNotifications is
         computed ONCE here and reused by both below. --}}
    @php $hasNotifications = \Illuminate\Support\Facades\Schema::hasTable('notifications'); $unreadCount = $hasNotifications ? (auth()->user()?->unreadNotifications()->count() ?? 0) : 0; @endphp
    {{-- Active-nav flags, computed ONCE and shared by the desktop and
         mobile menus (Haroon, 2026-12-04 - My Record highlight fix):
         "Employees" is active ONLY on the list / create / edit pages,
         never on a record page; "My Record" is active on /my-record
         and on your OWN employees.show page. The two rules used to
         live in two places (and mobile only knew routeIs('my-record')),
         so the menus could disagree - now they cannot. --}}
    @php
        // URGENT re-check (Haroon, 2026-12-04 - "My Record blue nahi ho
        // raha"): the old flags trusted ONLY the route name. If the
        // route name ever resolves differently on the live install
        // (stale route/view cache, or the record rendering through
        // employees.show), routeIs() silently returns false and the
        // highlight dies with no fallback. The URL path is the ground
        // truth, so it is checked FIRST now: /my-record lights up
        // My Record no matter how the route name resolves.
        // Nav audit (Haroon, 2026-12-04): ownership here must match
        // EmployeeController::actorEmployeeId() - linked users.employee_id
        // first (fresh DB read), else the employee whose email matches
        // the login email. The old code read only users.employee_id, so
        // an email-linked owner opening /employees/{ownId} directly got
        // NO blue link at all (F1). $navOwnerId is 0 when the login
        // owns nothing (fail closed). Employees now also lights on
        // ANOTHER employee's record page (F2) - own record lights
        // My Record, any other record lights Employees.
        $navOwnerId = (int) (\Illuminate\Support\Facades\DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
        if ($navOwnerId <= 0 && auth()->user()?->email) {
            $navOwnerId = (int) (\App\Models\Employee::where('email', auth()->user()->email)->value('id') ?? 0);
        }
        $shownEmployeeId = (function () {
            $param = request()->route('employee');
            // Master Report 8 (Team 3): the route param may be a
            // scalar ID, not a model - ?->id on a string/int throws
            // a 500. Model => its id; numeric scalar => the id
            // itself; anything else => 0 (no record shown).
            if ($param instanceof \App\Models\Employee) {
                return (int) $param->id;
            }
            if (is_numeric($param)) {
                return (int) $param;
            }

            return 0;
        })();
        $employeesActive = request()->is('employees', 'employees/create', 'employees/*/edit') || request()->routeIs('employees.index', 'employees.create', 'employees.edit') || (request()->routeIs('employees.show') && $shownEmployeeId > 0 && $shownEmployeeId !== $navOwnerId);
        $myRecordActive = request()->is('my-record') || request()->routeIs('my-record') || (request()->routeIs('employees.show') && $shownEmployeeId > 0 && $shownEmployeeId === $navOwnerId);
    @endphp
    <!-- Primary Navigation Menu -->
    <div class="max-w-[1600px] mx-auto px-4 sm:px-6">
        <div class="flex justify-between h-16">
            <div class="flex min-w-0 flex-1">
                <!-- Logo: FAST NUCES seal + two-line lockup (logo size is hard-capped, see application-logo) -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">
                        <x-application-logo class="h-10 w-10" />
                        <span class="flex flex-col leading-tight whitespace-nowrap">
                            <span class="text-sm font-bold tracking-tight text-slate-900 whitespace-nowrap">FAST NUCES - CFD</span>
                            <span class="text-xs font-semibold text-sky-700 whitespace-nowrap">Biometric Attendance</span>
                        </span>
                    </a>
                </div>

                <!-- Navigation Links: desktop nav starts at xl (1280px).
                     Primary row holds the 7 most-used links only. All other
                     links live in the "More" dropdown below - nothing is
                     hidden or removed, every link stays one click away.
                     (Admin used to have 16 links in one row and the bar cut
                     "Reports" to "Re"; the old hidden-scrollbar scroll area
                     is gone too, so the More panel is never clipped.) -->
                <div class="hidden min-w-0 flex-1 gap-0.5 overflow-visible xl:-my-px xl:ms-6 xl:flex">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                        {{ __('Dashboard') }}
                    </x-nav-link>
                    @can('view-department-employees')
                    {{-- Round 5 fix (Team 3 P1-2): the old active rule
                         (employees.*) also matched employees.show - so
                         on "My Record" BOTH Employees and My Record were
                         highlighted. Employees is active only on the list
                         / create / edit pages. --}}
                    <x-nav-link :href="route('employees.index')" :active="$employeesActive">
                        {{ __('Employees') }}
                    </x-nav-link>
                    @endcan
                    {{-- My Record (Haroon, 2026-12-04 - URGENT fix): a
                         DEDICATED /my-record route. The old link went
                         straight to employees.show with
                         users.employee_id and was wrapped in
                         @if(employee_id) - so for ANY login whose
                         account is not linked, "My Record" simply
                         VANISHED from the nav (desktop + mobile), and
                         for a deleted linked record it 404'd. The
                         link is now unconditional for every logged-in
                         user; the controller resolves the link and
                         explains when there is none. Active on
                         /my-record and on your own employees.show. --}}
                    @if($navOwnerId > 0)
                    <x-nav-link :href="route('my-record')" :active="$myRecordActive">
                        {{ __('My Record') }}
                    </x-nav-link>
                    @else
                    {{-- B33: unlinked login - the record page can only explain
                         that there is no record, so the link stays visible
                         but greyed, with a "not linked" note and tooltip,
                         instead of looking like a working link. --}}
                    <a href="{{ route('my-record') }}" title="Your account is not linked to an employee record yet - ask an admin to link it" class="inline-flex items-center px-1 pt-1 border-b-2 border-transparent text-sm font-medium leading-5 text-slate-600 whitespace-nowrap shrink-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">
                        {{ __('My Record') }} <span class="ml-1 text-xs font-normal">(not linked)</span>
                    </a>
                    @endif
                    <x-nav-link :href="route('punches.index')" :active="request()->routeIs('punches.*')">
                        {{ __('Attendance') }}
                    </x-nav-link>
                    <x-nav-link :href="route('punch-corrections.index')" :active="request()->routeIs('punch-corrections.*')">
                        {{ __('Corrections') }}
                    </x-nav-link>
                    <x-nav-link :href="route('leaves.index')" :active="request()->routeIs('leaves.*')">
                        {{ __('Leaves') }}
                    </x-nav-link>
                    @can('view-security-roster')
                    <x-nav-link :href="route('security-roster.index')" :active="request()->routeIs('security-roster.*')">
                        {{ __('Security Roster') }}
                    </x-nav-link>
                    @endcan
                    @can('view-reports')
                    {{-- F28: Monthly Report ka page Head ke liye 403 hai (sirf Admin/HR) - is liye Department Head ko yeh link dikhate hi nahi; Daily Report "More" menu mein rehta hai. --}}
                    {{-- Flow fix (2026-12-08): IT ke paas view-payroll nahi, is liye monthly kholne par 403 milta tha. IT ke liye Reports seedha Daily Report kholta hai (view-reports se chalta hai); baaki sab ke liye monthly hi rehta hai. --}}
                    @unless(auth()->user()?->isDepartmentManager())
                    {{-- Round 5 fix (Team 3 P1-2): the old active rule
                         (reports.*) also matched reports.daily - so on
                         the Daily page BOTH Reports and More were
                         highlighted. Reports is active only on the
                         page it links to (monthly, or daily for IT);
                         Daily lights up More for everyone else. --}}
                    <x-nav-link :href="auth()->user()?->isIt() ? route('reports.daily') : route('reports.monthly')" :active="auth()->user()?->isIt() ? request()->routeIs('reports.daily') : request()->routeIs('reports.monthly')">
                        {{ __('Reports') }}
                    </x-nav-link>
                    @endunless
                    @endcan
                    {{-- "More" menu, grouped (Round 5, Market gap 1): Setup
                         (Departments, Shifts, Devices, Users), Leave
                         (Leave Balances, Holidays), System (Daily Report,
                         Backups, Audit Log). Every link keeps its own
                         @can gate and stays one click away - nothing is
                         removed. The dropdown only renders when the user
                         can see at least one grouped link. Active state:
                         underlined sky when any grouped route is open. --}}
                    @canany(['manage-employees', 'manage-departments', 'manage-shifts', 'manage-devices', 'view-leave-balances', 'view-holidays', 'view-leave-encashment', 'view-reports', 'manage-backups', 'view-audit-log', 'manage-email-settings', 'manage-auto-checkout', 'manage-role-rights', 'manage-overtime', 'file-overtime', 'view-approvals', 'view-department-cards'])
                    {{-- Flow fix (2026-12-08): IT ke liye Reports seedha Daily Report kholta hai, is liye Daily page par More highlight nahi hona chahiye (warna Reports aur More dono highlight hote). Baaki sab ke liye Daily ab bhi More ko highlight karta hai. --}}
                    @php $moreActive = request()->routeIs('users.*', 'departments.*', 'shifts.*', 'devices.*', 'device-settings.*', 'overtime-approvals.*', 'leave-balances.*', 'holidays.*', 'shift-changes.*', 'year-end-encashment.*', 'backups.*', 'audit-logs.*', 'email-settings.*', 'auto-checkout-settings.*', 'role-rights.*', 'approvals.*') || (! auth()->user()?->isIt() && request()->routeIs('reports.daily')); @endphp
                    {{-- Round 5 fix (Market gap 1): the More panel is
                         grouped under headings, Setup / Leave / System,
                         so nine links stop looking like one long list.
                         A heading renders only when its group has at
                         least one link this user can see. --}}
                    @php
                        $moreSetup = auth()->user()->can('manage-departments') || auth()->user()->can('manage-shifts') || auth()->user()->can('manage-devices') || auth()->user()->can('manage-employees') || auth()->user()->can('view-department-cards');
                        $moreLeave = auth()->user()->can('view-leave-balances') || auth()->user()->can('view-holidays') || auth()->user()->can('view-leave-encashment');
                        $moreSystem = auth()->user()->can('view-reports') || auth()->user()->can('manage-backups') || auth()->user()->can('view-audit-log') || auth()->user()->can('manage-email-settings') || auth()->user()->can('manage-auto-checkout') || auth()->user()->can('manage-role-rights') || auth()->user()->can('manage-overtime') || auth()->user()->can('file-overtime') || auth()->user()->can('view-approvals');
                        // More mega-menu (Haroon, 2026-12-07, graphics fix
                        // round 2): har group ka apna column hota hai,
                        // Setup, Leave, System. Column count utna hi jitne
                        // groups user ko dikhte hain, taake koi column
                        // khali na rahe. Super admin ko teenon dikhte hain
                        // to teen columns, restricted role ko kam.
                        $moreCols = (int) $moreSetup + (int) $moreLeave + (int) $moreSystem;
                    @endphp
                    <div class="inline-flex shrink-0 items-center whitespace-nowrap">
                        <x-dropdown align="right" width="mega{{ $moreCols }}">
                            <x-slot name="trigger">
                                {{-- Round 5 fix (graphic fix 940c8a77, LOST in
                                     commit bbdf2a6d which rewrote this file):
                                     the trigger needs h-16 like the nav links
                                     so its bottom border sits on the same line
                                     as theirs, without it the More underline
                                     floats above the bar's baseline. --}}
                                <button type="button" aria-haspopup="true" :aria-expanded="open ? 'true' : 'false'" aria-label="More navigation" @if($moreActive) style="color:#0369a1;border-bottom-color:#0ea5e9;" 
                                @endif class="inline-flex h-16 items-center gap-1 px-1 pt-1 border-b-2 {{ $moreActive ? 'border-sky-500 text-sm font-medium leading-5 text-sky-700' : 'border-transparent text-sm font-medium leading-5 text-slate-600 hover:text-slate-700 hover:border-slate-300' }} whitespace-nowrap shrink-0 focus:outline-none focus:text-slate-700 focus:border-slate-300 transition duration-150 ease-in-out">
                                    {{ __('More') }}
                                    <svg class="h-4 w-4 fill-current" :style="open ? 'transform: rotate(180deg); transition: transform 150ms ease-in-out;' : 'transition: transform 150ms ease-in-out;'" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                                </button>
                            </x-slot>

                            <x-slot name="content">
                                {{-- More mega-menu (Haroon, 2026-12-07, graphics fix
                                     round 2): pehle ek w-48 column mein 17
                                     links ki ~600px strip banti thi jo laptop
                                     screen nigal jati thi aur page chhupa deti
                                     thi (blue Save button samait). Phir do
                                     columns hue, magar right column (System,
                                     8 links) left (Setup + Leave, 10 links)
                                     se chhota tha, to panel ke neeche right
                                     side khali rehti thi aur panel saadi list
                                     jaisa lagta tha. Ab har group ka apna
                                     column hai, Setup, Leave, System, 720px
                                     panel mein, to panel ~360px ka rehta hai,
                                     koi column aadha khali nahi lagta, aur har
                                     link ab bhi ek click door hai. Max-height
                                     + inner scroll SAFETY NET hai (chhota laptop
                                     ya zoomed view), layout nahi. Column count
                                     aur width inline style se aate hain,
                                     Tailwind class se nahi, kyunke Haroon pull
                                     ke baad hamesha npm run build nahi chalata
                                     (stale CSS par class ghaib ho jati).
                                     VISUAL ONLY: koi link, gate, route ya text
                                     nahi badla. Mobile menu neeche wala untouched
                                     hai, profile dropdown single w-48 column hi
                                     rehta hai. Panel xl (1280px) se neeche
                                     render hi nahi hota, to 390px phone par
                                     mobile menu use hota hai, overflow nahi. --}}
                                <div class="grid rounded-xl" style="grid-template-columns:repeat({{ $moreCols }}, minmax(0,1fr));max-height:70vh;overflow-y:auto;">
                                    @if($moreSetup)
                                    <div class="min-w-0">
                                <div class="px-4 pt-2 pb-1 text-xs font-bold uppercase tracking-wider text-sky-700">{{ __('Setup') }}</div>
                                @can('manage-departments')
                                <x-dropdown-link :href="route('departments.index')" :active="request()->routeIs('departments.index', 'departments.create', 'departments.show', 'departments.edit')" class="{{ request()->routeIs('departments.index', 'departments.create', 'departments.show', 'departments.edit') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Departments') }}
                                </x-dropdown-link>
                                @endcan
                                {{-- Department Directory (Haroon, 2026-12-06):
                                     read-only photo-card accordion. The
                                     Departments link above is management
                                     (admin-only); this one is the directory
                                     for Head / HR / anyone granted it. --}}
                                @can('view-department-cards')
                                <x-dropdown-link :href="route('departments.directory')" :active="request()->routeIs('departments.directory')" class="{{ request()->routeIs('departments.directory') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Department Directory') }}
                                </x-dropdown-link>
                                @endcan
                                @can('manage-shifts')
                                <x-dropdown-link :href="route('shifts.index')" :active="request()->routeIs('shifts.*')" class="{{ request()->routeIs('shifts.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Shifts') }}
                                </x-dropdown-link>
                                @endcan
                                @can('manage-devices')
                                <x-dropdown-link :href="route('devices.index')" :active="request()->routeIs('devices.*')" class="{{ request()->routeIs('devices.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Devices') }}
                                </x-dropdown-link>
                                {{-- Master Report 8 (Graphic): Device Settings
                                     had no nav link anywhere, reachable
                                     only by typing the URL (or from the
                                     Devices page button). Under Setup,
                                     next to Devices. --}}
                                <x-dropdown-link :href="route('device-settings.index')" :active="request()->routeIs('device-settings.*')" class="{{ request()->routeIs('device-settings.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Device Settings') }}
                                </x-dropdown-link>
                                @endcan
                                @can('manage-employees')
                                <x-dropdown-link :href="route('users.index')" :active="request()->routeIs('users.*')" class="{{ request()->routeIs('users.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Users') }}
                                </x-dropdown-link>
                                @endcan
                                    </div>
                                    @endif
                                    @if($moreLeave)
                                    <div class="min-w-0" @if($moreSetup) style="border-left:1px solid #e2e8f0;" @endif>
                                <div class="px-4 pt-2 pb-1 text-xs font-bold uppercase tracking-wider text-sky-700">{{ __('Leave') }}</div>
                                @can('view-leave-balances')
                                <x-dropdown-link :href="route('leave-balances.index')" :active="request()->routeIs('leave-balances.*')" class="{{ request()->routeIs('leave-balances.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Leave Balances') }}
                                </x-dropdown-link>
                                @endcan
                                @can('view-holidays-nav')
                                <x-dropdown-link :href="route('holidays.index')" :active="request()->routeIs('holidays.*')" class="{{ request()->routeIs('holidays.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Holidays') }}
                                </x-dropdown-link>
                                @endcan
                                {{-- Shift Changes (Haroon, 2026-12-04): every
                                     logged-in user files/views their own
                                     requests, the controller scopes the list
                                     (deciders see their scope, everyone else
                                     sees only their own). No @can here: the
                                     Leave heading already renders for every
                                     active login via view-holidays. --}}
                                <x-dropdown-link :href="route('shift-changes.index')" :active="request()->routeIs('shift-changes.*')" class="{{ request()->routeIs('shift-changes.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Shift Changes') }}
                                </x-dropdown-link>
                                @can('view-leave-encashment')
                                <x-dropdown-link :href="route('year-end-encashment.index')" :active="request()->routeIs('year-end-encashment.*')" class="{{ request()->routeIs('year-end-encashment.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Year-End Encashment') }}
                                </x-dropdown-link>
                                @endcan
                                    </div>
                                    @endif
                                    @if($moreSystem)
                                    <div class="min-w-0" @if($moreSetup || $moreLeave) style="border-left:1px solid #e2e8f0;" @endif>
                                <div class="px-4 pt-2 pb-1 text-xs font-bold uppercase tracking-wider text-sky-700">{{ __('System') }}</div>
                                @can('view-reports')
                                <x-dropdown-link :href="route('reports.daily')" :active="request()->routeIs('reports.daily')" class="{{ request()->routeIs('reports.daily') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Daily Report') }}
                                </x-dropdown-link>
                                @endcan
                                {{-- Master Report 8 (Graphic): Overtime
                                     Approvals had no nav link anywhere,
                                     reachable only from the payroll report
                                     button. Under System, next to the
                                     Daily Report (it is the payroll OT
                                     page). --}}
                                @canany(['manage-overtime', 'file-overtime'])
                                <x-dropdown-link :href="route('overtime-approvals.index')" :active="request()->routeIs('overtime-approvals.*')" class="{{ request()->routeIs('overtime-approvals.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Overtime Approvals') }}
                                </x-dropdown-link>
                                @endcanany
                                @can('manage-backups')
                                <x-dropdown-link :href="route('backups.index')" :active="request()->routeIs('backups.*')" class="{{ request()->routeIs('backups.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Backups') }}
                                </x-dropdown-link>
                                @endcan
                                @can('view-audit-log')
                                <x-dropdown-link :href="route('audit-logs.index')" :active="request()->routeIs('audit-logs.*')" class="{{ request()->routeIs('audit-logs.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Audit Trail') }}
                                </x-dropdown-link>
                                @endcan
                                {{-- Round 6 P1: Email Settings had NO nav link anywhere,
                                     the admin-only page was reachable only by typing
                                     the URL. It lives under System, admin-only. --}}
                                @can('manage-email-settings')
                                <x-dropdown-link :href="route('email-settings.index')" :active="request()->routeIs('email-settings.*')" class="{{ request()->routeIs('email-settings.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Email Settings') }}
                                </x-dropdown-link>
                                @endcan
                                {{-- Auto Check-Out Settings (Haroon, 2026-12-04):
                                     the global switch - admin-only, under System. --}}
                                @can('manage-auto-checkout')
                                <x-dropdown-link :href="route('auto-checkout-settings.index')" :active="request()->routeIs('auto-checkout-settings.*')" class="{{ request()->routeIs('auto-checkout-settings.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Auto Check-Out') }}
                                </x-dropdown-link>
                                @endcan
                                {{-- Role Rights (Haroon, 2026-12-06): role-level
                                     permission toggles - super_admin only,
                                     under System. The page itself is never
                                     a toggle. --}}
                                @can('manage-role-rights')
                                <x-dropdown-link :href="route('role-rights.index')" :active="request()->routeIs('role-rights.*')" class="{{ request()->routeIs('role-rights.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Role Rights') }}
                                </x-dropdown-link>
                                @endcan
                                {{-- Maker-checker queue (Haroon, 2026-12-06,
                                     Phase 3): pending second-admin approvals
                                     - admin / super_admin only, under System.
                                     The count is the pending queue size. --}}
                                @can('view-approvals')
                                @php $pendingApprovals = \App\Models\ApprovalRequest::pendingCount(); @endphp
                                <x-dropdown-link :href="route('approvals.index')" :active="request()->routeIs('approvals.*')" class="{{ request()->routeIs('approvals.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Pending Approvals') }}{{ $pendingApprovals > 0 ? ' ('.$pendingApprovals.')' : '' }}
                                </x-dropdown-link>
                                @endcan
                                    </div>
                                @endif
                                </div>
                            </x-slot>
                        </x-dropdown>
                    </div>
                    @endcanany
                </div>
            </div>

            {{-- Notifications bell (Panel P1): unread in-app leave-decision
                 notifications. Icon-only bell (not a text link) so the nav
                 keeps room for the links; the count is only read when the
                 table exists, so a pre-migration install never 500s. --}}
            @if($hasNotifications)
            <div class="hidden shrink-0 xl:flex xl:items-center xl:ms-2">
                <a href="{{ route('notifications.index') }}" aria-label="Notifications" class="relative inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg p-3 {{ request()->routeIs('notifications.*') ? 'text-sky-700 bg-sky-50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }} focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">
                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                    </svg>
                    @if($unreadCount > 0)
                        <span class="absolute -top-0.5 -right-0.5 inline-flex items-center justify-center rounded-full bg-sky-700 px-1.5 py-0.5 text-xs font-bold leading-none text-white ring-1 ring-white">{{ $unreadCount }}</span>
                    @endif
                </a>
            </div>
            @endif

            <!-- Settings Dropdown -->
            <div class="hidden shrink-0 xl:flex xl:items-center xl:ms-4">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        {{-- Round 5 fix (Team 3 P1-4): aria-expanded was a
                             static "false" - a screen reader always heard
                             the menu as closed. Bound to the dropdown's
                             Alpine open state, like the hamburger below. --}}
                        <button aria-haspopup="true" :aria-expanded="open ? 'true' : 'false'" class="inline-flex min-h-11 items-center gap-2 px-3 py-2.5 border border-transparent text-sm leading-4 font-medium rounded-lg text-slate-600 bg-white hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 transition ease-in-out duration-150">
                            {{-- Round 6 P1: the uploaded photo now shows in the top bar -
                                 the old hard-coded single-initial span never showed it. --}}
                            <x-profile-photo :photo="Auth::user()->photoUrl()" :name="Auth::user()->name" size="h-8 w-8" />
                            {{-- Name + role sit side by side with a real gap:
                                 previously two bare <div>s were flex items in a
                                 row with no gap, rendering "Haroon HaiderAdmin". --}}
                            {{-- Round 5 fix (Team 3 P1-3): a long display name
                                 stretched the bar past 1280px - the name now
                                 truncates at 220px; the avatar + role badge
                                 stay fully visible. --}}
                            <span class="flex min-w-0 items-center gap-2 whitespace-nowrap">
                                <span class="max-w-[220px] truncate text-sm font-medium text-slate-700" style="max-width:220px">{{ Auth::user()->name }}</span>
                                <span class="inline-flex shrink-0 items-center rounded-full bg-sky-100 px-2 py-0.5 text-xs font-bold leading-none text-sky-700 ring-1 ring-inset ring-sky-600/20">{{ ucfirst(str_replace('_', ' ', Auth::user()->effectiveRole())) }}</span>
                            </span>

                            <span class="ms-1 shrink-0">
                                <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                </svg>
                            </span>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        {{-- My Record header rule (Haroon, 2026-12-06): the
                             record page no longer shows name/email - they
                             live ONLY here, in the profile-picture
                             dropdown (desktop + the mobile menu below). --}}
                        <div class="border-b border-slate-100 px-4 py-3">
                            <p class="truncate text-sm font-semibold text-slate-900">{{ Auth::user()->name }}</p>
                            <p class="truncate text-xs text-slate-600">{{ Auth::user()->email }}</p>
                        </div>
                        {{-- Master Report 8 P1: Profile and Change Password
                             used to share the same active rule
                             (profile.*), so BOTH lit blue on /profile.
                             They never do now: Profile is active on the
                             profile page, Change Password only when the
                             password section is open (?section=password
                             - the fragment alone never reaches the
                             server, so the link carries it as a query
                             too; the #password anchor still scrolls
                             to and opens the section). --}}
                        <x-dropdown-link :href="route('profile.edit')" :active="request()->routeIs('profile.*') && request('section') !== 'password'" class="{{ request()->routeIs('profile.*') && request('section') !== 'password' ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                            {{ __('Profile') }}
                        </x-dropdown-link>

                        <x-dropdown-link :href="route('profile.edit', ['section' => 'password']).'#password'" :active="request()->routeIs('profile.*') && request('section') === 'password'" class="{{ request()->routeIs('profile.*') && request('section') === 'password' ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                            {{ __('Change Password') }}
                        </x-dropdown-link>

                        <!-- Authentication -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf

                            <x-dropdown-link :href="route('logout')"
                                    data-submit-closest-form>
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center xl:hidden">
                <button @click="open = ! open" :aria-expanded="open ? 'true' : 'false'" aria-controls="responsive-menu" aria-label="Toggle navigation menu" class="inline-flex min-h-11 min-w-11 items-center justify-center p-3 rounded-lg text-slate-600 hover:text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus:bg-slate-100 focus:text-slate-700 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    {{-- UX review must-fix 4 (2026-12-12): menu par zyada se zyada
         unchai + andar scroll, warna admin ke ~25 links phone ki
         screen se lambay ho kar Profile/Log Out ko pohanch se
         bahar kar dete thay (nav sticky hai). Yeh sirf menu ke
         andar scroll hai - page ka sideways scroll NAHI hai. --}}
    <div id="responsive-menu" :class="{'block': open, 'hidden': ! open}" class="hidden max-h-[calc(100dvh-4rem)] overflow-y-auto xl:hidden">
        <div class="pt-2 pb-3 space-y-1">
            {{-- Mobile menu order mirrors the desktop bar (nav audit,
                 Haroon 2026-12-04): Dashboard, Employees, My Record,
                 Attendance, Corrections, Leaves, Reports, Notifications,
                 then the same Setup / Leave / System groups as the
                 desktop "More" dropdown - previously My Record sat 14th,
                 Daily sat top-level, and the Setup order differed. --}}
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                {{ __('Dashboard') }}
            </x-responsive-nav-link>
            @can('view-department-employees')
            {{-- Round 5 fix (Team 3 P1-2): same double-active fix as the
                 desktop nav - employees.* also matched employees.show. --}}
            <x-responsive-nav-link :href="route('employees.index')" :active="$employeesActive">
                {{ __('Employees') }}
            </x-responsive-nav-link>
            @endcan
            {{-- My Record (Haroon, 2026-12-04 - URGENT fix): unconditional,
                 same as the desktop link - the old @if(employee_id)
                 made it vanish for unlinked logins. --}}
            @if($navOwnerId > 0)
            <x-responsive-nav-link :href="route('my-record')" :active="$myRecordActive">
                {{ __('My Record') }}
            </x-responsive-nav-link>
            @else
            {{-- B33: unlinked login - greyed with a "not linked" note (see the desktop link above). --}}
            <a href="{{ route('my-record') }}" title="Your account is not linked to an employee record yet - ask an admin to link it" class="flex min-h-11 w-full items-center ps-3 pe-4 py-3 border-l-4 border-transparent text-start text-base font-medium text-slate-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">
                {{ __('My Record') }} <span class="text-xs font-normal">(not linked)</span>
            </a>
            @endif
            <x-responsive-nav-link :href="route('punches.index')" :active="request()->routeIs('punches.*')">
                {{ __('Attendance') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('punch-corrections.index')" :active="request()->routeIs('punch-corrections.*')">
                {{ __('Corrections') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('leaves.index')" :active="request()->routeIs('leaves.*')">
                {{ __('Leaves') }}
            </x-responsive-nav-link>
            @can('view-security-roster')
            <x-responsive-nav-link :href="route('security-roster.index')" :active="request()->routeIs('security-roster.*')">
                {{ __('Security Roster') }}
            </x-responsive-nav-link>
            @endcan
            @can('view-reports')
            {{-- F28: Monthly Report Head ke liye 403 hai - mobile menu mein bhi Head ko yeh link nahi dikhate. --}}
            {{-- Flow fix (2026-12-08): IT ke liye Reports seedha Daily Report kholta hai (monthly par 403 milta tha, view-payroll nahi). --}}
            @unless(auth()->user()?->isDepartmentManager())
            <x-responsive-nav-link :href="auth()->user()?->isIt() ? route('reports.daily') : route('reports.monthly')" :active="auth()->user()?->isIt() ? request()->routeIs('reports.daily') : request()->routeIs('reports.monthly')">
                {{ __('Reports') }}
            </x-responsive-nav-link>
            @endunless
            @endcan
            {{-- Round 5 fix (Team 3 P1-1): the mobile Notifications link
                 itself had NO table guard - only the count badge inside
                 it was guarded, so on a pre-migration install the link
                 rendered and its page 500'd. The whole link is gated
                 now, and it reuses the count computed once at the top
                 of this file (Technical P2-6). --}}
            @if($hasNotifications)
            <x-responsive-nav-link :href="route('notifications.index')" :active="request()->routeIs('notifications.*')">
                {{ __('Notifications') }}
                @if($unreadCount > 0)
                    <span class="ml-1 inline-flex items-center justify-center rounded-full bg-sky-700 px-2 py-0.5 text-xs font-bold text-white ring-1 ring-inset ring-sky-600/20">{{ $unreadCount }}</span>
                @endif
            </x-responsive-nav-link>
            @endif
            @canany(['manage-departments', 'manage-shifts', 'manage-devices', 'manage-employees', 'view-department-cards'])
            <div class="px-4 pt-3 pb-1 text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Setup') }}</div>
            @endcanany
            @can('manage-departments')
            <x-responsive-nav-link :href="route('departments.index')" :active="request()->routeIs('departments.index', 'departments.create', 'departments.show', 'departments.edit')">
                {{ __('Departments') }}
            </x-responsive-nav-link>
            @endcan
            {{-- Department Directory (Haroon, 2026-12-06): read-only
                 photo-card accordion (Head / HR / granted users). --}}
            @can('view-department-cards')
            <x-responsive-nav-link :href="route('departments.directory')" :active="request()->routeIs('departments.directory')">
                {{ __('Department Directory') }}
            </x-responsive-nav-link>
            @endcan
            @can('manage-shifts')
            <x-responsive-nav-link :href="route('shifts.index')" :active="request()->routeIs('shifts.*')">
                {{ __('Shifts') }}
            </x-responsive-nav-link>
            @endcan
            @can('manage-devices')
            <x-responsive-nav-link :href="route('devices.index')" :active="request()->routeIs('devices.*')">
                {{ __('Devices') }}
            </x-responsive-nav-link>
            {{-- Master Report 8 (Graphic): Device Settings, same as
                 desktop - under Setup, next to Devices. --}}
            <x-responsive-nav-link :href="route('device-settings.index')" :active="request()->routeIs('device-settings.*')">
                {{ __('Device Settings') }}
            </x-responsive-nav-link>
            @endcan
            @can('manage-employees')
            <x-responsive-nav-link :href="route('users.index')" :active="request()->routeIs('users.*')">
                {{ __('Users') }}
            </x-responsive-nav-link>
            @endcan
            @canany(['view-leave-balances', 'view-holidays', 'view-leave-encashment'])
            <div class="px-4 pt-3 pb-1 text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Leave') }}</div>
            @endcanany
            @can('view-leave-balances')
            <x-responsive-nav-link :href="route('leave-balances.index')" :active="request()->routeIs('leave-balances.*')">
                {{ __('Leave Balances') }}
            </x-responsive-nav-link>
            @endcan
            @can('view-holidays-nav')
            <x-responsive-nav-link :href="route('holidays.index')" :active="request()->routeIs('holidays.*')">
                {{ __('Holidays') }}
            </x-responsive-nav-link>
            @endcan
            {{-- Shift Changes (Master Report 8, Team 3): same Leave
                 group as its heading above - the mobile link was
                 ungated and orphaned from the heading (desktop keeps
                 it inside @if($moreLeave)). The controller still
                 scopes the list per user. --}}
            @canany(['view-leave-balances', 'view-holidays', 'view-leave-encashment'])
            <x-responsive-nav-link :href="route('shift-changes.index')" :active="request()->routeIs('shift-changes.*')">
                {{ __('Shift Changes') }}
            </x-responsive-nav-link>
            @endcanany
            {{-- Master Report 8 P2: Year-End Encashment moved into the
                 Leave group (it sat between Employees and My Record
                 before) - mobile now mirrors the desktop More
                 dropdown order. --}}
            @can('view-leave-encashment')
            <x-responsive-nav-link :href="route('year-end-encashment.index')" :active="request()->routeIs('year-end-encashment.*')">
                {{ __('Year-End Encashment') }}
            </x-responsive-nav-link>
            @endcan
            @canany(['view-reports', 'manage-backups', 'view-audit-log', 'manage-email-settings', 'manage-auto-checkout', 'manage-role-rights', 'manage-overtime', 'file-overtime', 'view-approvals'])
            <div class="px-4 pt-3 pb-1 text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('System') }}</div>
            @endcanany
            @can('view-reports')
            <x-responsive-nav-link :href="route('reports.daily')" :active="request()->routeIs('reports.daily')">
                {{ __('Daily Report') }}
            </x-responsive-nav-link>
            @endcan
            {{-- Master Report 8 (Graphic): Overtime Approvals, same as
                 desktop - under System, next to the Daily Report. --}}
            @canany(['manage-overtime', 'file-overtime'])
            <x-responsive-nav-link :href="route('overtime-approvals.index')" :active="request()->routeIs('overtime-approvals.*')">
                {{ __('Overtime Approvals') }}
            </x-responsive-nav-link>
            @endcanany
            @can('manage-backups')
            <x-responsive-nav-link :href="route('backups.index')" :active="request()->routeIs('backups.*')">
                {{ __('Backups') }}
            </x-responsive-nav-link>
            @endcan
            @can('view-audit-log')
            <x-responsive-nav-link :href="route('audit-logs.index')" :active="request()->routeIs('audit-logs.*')">
                {{ __('Audit Trail') }}
            </x-responsive-nav-link>
            @endcan
            @can('manage-email-settings')
            <x-responsive-nav-link :href="route('email-settings.index')" :active="request()->routeIs('email-settings.*')">
                {{ __('Email Settings') }}
            </x-responsive-nav-link>
            @endcan
            {{-- Auto Check-Out Settings (Haroon, 2026-12-04): same as
                 desktop - admin-only, under System. --}}
            @can('manage-auto-checkout')
            <x-responsive-nav-link :href="route('auto-checkout-settings.index')" :active="request()->routeIs('auto-checkout-settings.*')">
                {{ __('Auto Check-Out') }}
            </x-responsive-nav-link>
            @endcan
            {{-- Role Rights (Haroon, 2026-12-06): same as desktop -
                 super_admin only, under System. --}}
            @can('manage-role-rights')
            <x-responsive-nav-link :href="route('role-rights.index')" :active="request()->routeIs('role-rights.*')">
                {{ __('Role Rights') }}
            </x-responsive-nav-link>
            @endcan
            {{-- Maker-checker queue (Haroon, 2026-12-06, Phase 3):
                 same as desktop - admin / super_admin only, under
                 System. --}}
            @can('view-approvals')
            @php $pendingApprovalsMobile = \App\Models\ApprovalRequest::pendingCount(); @endphp
            <x-responsive-nav-link :href="route('approvals.index')" :active="request()->routeIs('approvals.*')">
                {{ __('Pending Approvals') }}{{ $pendingApprovalsMobile > 0 ? ' ('.$pendingApprovalsMobile.')' : '' }}
            </x-responsive-nav-link>
            @endcan
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-slate-200">
            <div class="px-4 flex items-center gap-3">
                {{-- Round 6 P1: photo in the mobile menu too, not just desktop. --}}
                <x-profile-photo :photo="Auth::user()->photoUrl()" :name="Auth::user()->name" size="h-10 w-10" />
                <div class="min-w-0">
                    <div class="font-medium text-base text-slate-900 truncate">{{ Auth::user()->name }}</div>
                    <div class="font-medium text-sm text-slate-600 truncate">{{ Auth::user()->email }}</div>
                    <div class="mt-1"><span class="inline-flex items-center rounded-full bg-sky-100 px-2 py-0.5 text-xs font-bold leading-none text-sky-700 ring-1 ring-inset ring-sky-600/20">{{ ucfirst(str_replace('_', ' ', Auth::user()->effectiveRole())) }}</span></div>
                </div>
            </div>

            <div class="mt-3 space-y-1">
                {{-- Master Report 8 P1: same split as the desktop
                     dropdown - Profile is active on the profile page,
                     Change Password only with ?section=password. --}}
                <x-responsive-nav-link :href="route('profile.edit')" :active="request()->routeIs('profile.*') && request('section') !== 'password'">
                    {{ __('Profile') }}
                </x-responsive-nav-link>

                <x-responsive-nav-link :href="route('profile.edit', ['section' => 'password']).'#password'" :active="request()->routeIs('profile.*') && request('section') === 'password'">
                    {{ __('Change Password') }}
                </x-responsive-nav-link>

                <!-- Authentication -->
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                            data-submit-closest-form>
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>
