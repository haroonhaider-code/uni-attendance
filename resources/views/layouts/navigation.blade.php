<nav x-data="{ open: false }" class="sticky top-0 z-40 bg-white/95 border-b border-slate-200 shadow-sm backdrop-blur">
        {{-- Unread-notifications count har page load par DO dafa query hoti
        thi (desktop bell + mobile menu) — ab yahan EK
        dafa, dono neeche reuse karte hain. Schema guard pre-migration install
        ko 500 se bachata hai. hasTable check bhi pehle 3
        dafa chalta tha (yahan + desktop bell + mobile link)
        — $hasNotifications yahan EK dafa compute hota hai aur dono
        neeche reuse karte hain. --}}
    @php $hasNotifications = \Illuminate\Support\Facades\Schema::hasTable('notifications'); $unreadCount = $hasNotifications ? (auth()->user()?->unreadNotifications()->count() ?? 0) : 0; @endphp
        {{-- Active-nav flags, EK dafa compute hote hain aur desktop + mobile
        menus dono share karte hain (My Record highlight fix): 'Employees' sirf
        list / create / edit pages par active hai, kabhi record
        page par nahi; 'My Record' /my-record par aur apne KHUD ke
        employees.show page par active hai. Pehle ye do rules do jagah
        rehte the (aur mobile sirf routeIs('my-record') janta tha), is liye menus
        disagree kar sakte the — ab nahi kar sakte. --}}
    @php
        // URGENT re-check: purane flags sirf route name par bharosa karte the.
        // Agar route name live install par kabhi alag resolve ho
        // (stale route/view cache, ya record employees.show se render ho),
        // to routeIs() khamoshi se false deta hai aur highlight bina
        // fallback ke mar jata hai. URL path asal sach hai, is liye
        // pehle woh check hota hai: /my-record par My Record har haal mein
        // highlight hota hai,
        // route name kuch bhi ho.
        // Nav audit: ownership yahan EmployeeController::actorEmployeeId()
        // jaisi honi chahiye — pehle linked users.employee_id (fresh DB read),
        // warna woh employee jis ki email login email se milti ho. Purana code
        // sirf users.employee_id parhta tha, is liye email-linked owner
        // /employees/{ownId} seedha kholne par koi blue link hi nahi pata tha (F1).
        // $navOwnerId 0 hota hai jab login kuch own na kare (fail closed).
        // Employees ab doosre employee ke record page par bhi highlight hota hai
        // (F2) — apna record My Record ko,
        // kisi aur ka record Employees ko highlight karta hai.
        $navOwnerId = (int) (\Illuminate\Support\Facades\DB::table('users')->where('id', auth()->id())->value('employee_id') ?? 0);
        if ($navOwnerId <= 0 && auth()->user()?->email) {
            $navOwnerId = (int) (\App\Models\Employee::where('email', auth()->user()->email)->value('id') ?? 0);
        }
        $shownEmployeeId = (function () {
            $param = request()->route('employee');
            // Route param scalar ID bhi ho sakta hai, model nahi — string/int par ?->id
            // 500 throw karta hai. Model ho to us ki id; numeric scalar ho to wohi id;
            // kuch aur ho to 0 (koi record nahi dikh raha).
            //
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
    <div class="max-w-[1600px] mx-auto px-4 sm:px-6" style="max-width:1600px">
        <div class="flex justify-between h-16">
            <div class="flex min-w-0 flex-1">
                <!-- Logo: FAST NUCES seal + two-line lockup (logo size is hard-capped, see application-logo) -->
                <div class="shrink-0 flex items-center">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded-lg">
                        <x-application-logo class="h-10 w-10" />
                        <span class="flex flex-col leading-tight whitespace-nowrap">
                            <span class="text-sm font-bold tracking-tight text-slate-900 whitespace-nowrap">FAST NUCES &mdash; CFD</span>
                            <span class="text-xs font-semibold text-sky-700 whitespace-nowrap">Biometric Attendance</span>
                        </span>
                    </a>
                </div>

                                <!-- Navigation Links: desktop nav xl (1280px) se shuru hoti hai. Primary
                    row mein sirf 7 sab se zyada use hone wale links
                    hain. Baqi sab links neeche 'More' dropdown mein hain — kuch
                    chhupa ya remove nahi, har link ek click par hai. (Admin
                    ke paas pehle ek row mein 16 links the aur bar
                    'Reports' ko 'Re' kaat deta tha; purana hidden-scrollbar scroll area bhi
                    khatam hai, is liye More panel kabhi clip nahi hota.) -->
                <div class="hidden min-w-0 flex-1 gap-0.5 overflow-visible xl:-my-px xl:ms-6 xl:flex">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                        {{ __('Dashboard') }}
                    </x-nav-link>
                    @can('view-department-employees')
                                        {{-- Purana active rule (employees.*) employees.show ko bhi
                        match karta tha — is liye 'My
                        Record' par Employees AUR My Record dono
                        highlight hote the. Employees sirf list /
                        create / edit pages par active hai. --}}
                    <x-nav-link :href="route('employees.index')" :active="$employeesActive">
                        {{ __('Employees') }}
                    </x-nav-link>
                    @endcan
                                        {{-- My Record: DEDICATED /my-record route. Purana link
                        seedha employees.show par jata tha users.employee_id ke
                        saath aur @if(employee_id) mein wrapped tha —
                        is liye kisi bhi login ka account
                        link nahi tha to 'My Record' nav
                        se BILKUL GHAIB ho jata tha (desktop
                        + mobile), aur deleted linked record par
                        404 deta tha. Link ab har logged-in
                        user ke liye unconditional hai; controller link
                        resolve karta hai aur jab koi record
                        na ho to batata hai. Active /my-record
                        par aur apne employees.show par. --}}
                    <x-nav-link :href="route('my-record')" :active="$myRecordActive">
                        {{ __('My Record') }}
                    </x-nav-link>
                    <x-nav-link :href="route('punches.index')" :active="request()->routeIs('punches.*')">
                        {{ __('Attendance') }}
                    </x-nav-link>
                    <x-nav-link :href="route('punch-corrections.index')" :active="request()->routeIs('punch-corrections.*')">
                        {{ __('Corrections') }}
                    </x-nav-link>
                    <x-nav-link :href="route('leaves.index')" :active="request()->routeIs('leaves.*')">
                        {{ __('Leaves') }}
                    </x-nav-link>
                    @can('view-reports')
                                        {{-- Purana active rule (reports.*) reports.daily ko bhi match karta
                        tha — is liye Daily page par Reports AUR
                        More dono highlight hote the. Reports sirf us monthly
                        report par active hai jis ka ye link hai;
                        Daily par More highlight hota hai. --}}
                    <x-nav-link :href="route('reports.monthly')" :active="request()->routeIs('reports.monthly')">
                        {{ __('Reports') }}
                    </x-nav-link>
                    @endcan
                                        {{-- 'More' menu, grouped: Setup (Departments, Shifts, Devices, Users), Leave
                        (Leave Balances, Holidays), System (Daily Report, Backups, Audit Log).
                        Har link ka apna @can gate rehta hai aur
                        har link ek click par hai — kuch remove
                        nahi hua. Dropdown tab hi render hota hai jab
                        user kam se kam ek grouped link dekh sakta
                        ho. Active state: jab koi grouped route khula ho
                        to sky underline. --}}
                    @canany(['manage-employees', 'manage-departments', 'manage-shifts', 'manage-devices', 'view-leave-balances', 'view-holidays', 'view-leave-encashment', 'view-reports', 'manage-backups', 'view-audit-log', 'manage-email-settings', 'manage-auto-checkout', 'manage-overtime', 'file-overtime'])
                    @php $moreActive = request()->routeIs('users.*', 'departments.*', 'shifts.*', 'devices.*', 'device-settings.*', 'overtime-approvals.*', 'leave-balances.*', 'holidays.*', 'shift-changes.*', 'year-end-encashment.*', 'reports.daily', 'backups.*', 'audit-logs.*', 'email-settings.*', 'auto-checkout-settings.*'); @endphp
                                        {{-- More panel headings ke neeche grouped hai — Setup
                        / Leave / System — taake nau links ek
                        lambi list na lagen. Heading tab hi render hoti
                        hai jab us group mein kam se kam ek
                        link is user ko dikh sakti ho. --}}
                    @php
                        $moreSetup = auth()->user()->can('manage-departments') || auth()->user()->can('manage-shifts') || auth()->user()->can('manage-devices') || auth()->user()->can('manage-employees');
                        $moreLeave = auth()->user()->can('view-leave-balances') || auth()->user()->can('view-holidays') || auth()->user()->can('view-leave-encashment');
                        $moreSystem = auth()->user()->can('view-reports') || auth()->user()->can('manage-backups') || auth()->user()->can('view-audit-log') || auth()->user()->can('manage-email-settings') || auth()->user()->can('manage-auto-checkout') || auth()->user()->can('manage-overtime') || auth()->user()->can('file-overtime');
                    @endphp
                    <div class="inline-flex shrink-0 items-center whitespace-nowrap">
                        <x-dropdown align="right" width="48">
                            <x-slot name="trigger">
                                                                {{-- Trigger ko nav links jaisa
                                    h-16 chahiye taake us ki
                                    bottom border un ki line
                                    par baithe — warna More
                                    underline bar ki baseline se
                                    upar tairti hai. --}}
                                <button type="button" aria-haspopup="true" :aria-expanded="open.toString()" aria-label="More navigation" @if($moreActive) style="color:#0369a1;border-bottom-color:#0ea5e9;" @endif class="inline-flex h-16 items-center gap-1 px-1 pt-1 border-b-2 {{ $moreActive ? 'border-sky-500 text-sm font-medium leading-5 text-sky-700' : 'border-transparent text-sm font-medium leading-5 text-slate-600 hover:text-slate-700 hover:border-slate-300' }} whitespace-nowrap shrink-0 focus:outline-none focus:text-slate-700 focus:border-slate-300 transition duration-150 ease-in-out">
                                    {{ __('More') }}
                                    <svg class="h-4 w-4 fill-current" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                                </button>
                            </x-slot>

                            <x-slot name="content">
                                @if($moreSetup)
                                <div class="px-4 pt-2 pb-1 text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Setup') }}</div>
                                @can('manage-departments')
                                <x-dropdown-link :href="route('departments.index')" class="{{ request()->routeIs('departments.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Departments') }}
                                </x-dropdown-link>
                                @endcan
                                @can('manage-shifts')
                                <x-dropdown-link :href="route('shifts.index')" class="{{ request()->routeIs('shifts.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Shifts') }}
                                </x-dropdown-link>
                                @endcan
                                @can('manage-devices')
                                <x-dropdown-link :href="route('devices.index')" class="{{ request()->routeIs('devices.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Devices') }}
                                </x-dropdown-link>
                                                                {{-- Device Settings ka nav mein koi
                                    link nahi tha — sirf URL
                                    type karke (ya Devices page ke
                                    button se) khulta tha. Setup ke
                                    neeche, Devices ke paas. --}}
                                <x-dropdown-link :href="route('device-settings.index')" class="{{ request()->routeIs('device-settings.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Device Settings') }}
                                </x-dropdown-link>
                                @endcan
                                @can('manage-employees')
                                <x-dropdown-link :href="route('users.index')" class="{{ request()->routeIs('users.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Users') }}
                                </x-dropdown-link>
                                @endcan
                                @endif
                                @if($moreLeave)
                                <div class="px-4 pt-3 pb-1 text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Leave') }}</div>
                                @can('view-leave-balances')
                                <x-dropdown-link :href="route('leave-balances.index')" class="{{ request()->routeIs('leave-balances.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Leave Balances') }}
                                </x-dropdown-link>
                                @endcan
                                @can('view-holidays-nav')
                                <x-dropdown-link :href="route('holidays.index')" class="{{ request()->routeIs('holidays.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Holidays') }}
                                </x-dropdown-link>
                                @endcan
                                                                {{-- Shift Changes: har logged-in user apni requests
                                    file/dekh sakta hai — controller list ko
                                    scope karta hai (deciders ko apna scope,
                                    baqi sab ko sirf apni). Yahan koi
                                    @can nahi: Leave heading har active login
                                    ko view-holidays se waise hi render hoti
                                    hai. --}}
                                <x-dropdown-link :href="route('shift-changes.index')" class="{{ request()->routeIs('shift-changes.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Shift Changes') }}
                                </x-dropdown-link>
                                @can('view-leave-encashment')
                                <x-dropdown-link :href="route('year-end-encashment.index')" class="{{ request()->routeIs('year-end-encashment.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Year-End Encashment') }}
                                </x-dropdown-link>
                                @endcan
                                @endif
                                @if($moreSystem)
                                <div class="px-4 pt-3 pb-1 text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('System') }}</div>
                                @can('view-reports')
                                <x-dropdown-link :href="route('reports.daily')" class="{{ request()->routeIs('reports.daily') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Daily Report') }}
                                </x-dropdown-link>
                                @endcan
                                                                {{-- Overtime Approvals ka nav mein
                                    koi link nahi tha —
                                    sirf payroll report ke button
                                    se khulta tha. System ke
                                    neeche, Daily Report ke paas
                                    (ye payroll OT page hai). --}}
                                @canany(['manage-overtime', 'file-overtime'])
                                <x-dropdown-link :href="route('overtime-approvals.index')" class="{{ request()->routeIs('overtime-approvals.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Overtime Approvals') }}
                                </x-dropdown-link>
                                @endcanany
                                @can('manage-backups')
                                <x-dropdown-link :href="route('backups.index')" class="{{ request()->routeIs('backups.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Backups') }}
                                </x-dropdown-link>
                                @endcan
                                @can('view-audit-log')
                                <x-dropdown-link :href="route('audit-logs.index')" class="{{ request()->routeIs('audit-logs.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Audit Trail') }}
                                </x-dropdown-link>
                                @endcan
                                                                {{-- Email Settings ka nav mein KOI link nahi
                                    tha — admin-only page sirf URL type karke
                                    khulta tha. System ke neeche hai, admin-only. --}}
                                @can('manage-email-settings')
                                <x-dropdown-link :href="route('email-settings.index')" class="{{ request()->routeIs('email-settings.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Email Settings') }}
                                </x-dropdown-link>
                                @endcan
                                                                {{-- Auto Check-Out Settings: global switch
                                    — admin-only, System ke neeche. --}}
                                @can('manage-auto-checkout')
                                <x-dropdown-link :href="route('auto-checkout-settings.index')" class="{{ request()->routeIs('auto-checkout-settings.*') ? 'bg-sky-50 font-semibold !text-sky-700' : '' }}">
                                    {{ __('Auto Check-Out') }}
                                </x-dropdown-link>
                                @endcan
                                @endif
                            </x-slot>
                        </x-dropdown>
                    </div>
                    @endcanany
                </div>
            </div>

                        {{-- Notifications bell: unread in-app leave-decision notifications. Icon-only bell hai (text
                link nahi) taake nav mein links ke liye jagah bache;
                count tab hi parha jata hai jab table maujood ho,
                taake pre-migration install kabhi 500 na de. --}}
            @if($hasNotifications)
            <div class="hidden shrink-0 xl:flex xl:items-center xl:ms-2">
                <a href="{{ route('notifications.index') }}" aria-label="Notifications" class="relative inline-flex items-center rounded-lg p-2 {{ request()->routeIs('notifications.*') ? 'text-sky-700 bg-sky-50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }} focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    <svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                    </svg>
                    @if($unreadCount > 0) {{-- Badge sirf tab dikhta hai jab unreadCount 0 se zyada ho — koi unread notification na ho to badge bilkul nahi dikhta. --}}
                        <span class="absolute -top-0.5 -right-0.5 inline-flex items-center justify-center rounded-full bg-sky-700 px-1.5 py-0.5 text-xs font-bold leading-none text-white">{{ $unreadCount }}</span>
                    @endif
                </a>
            </div>
            @endif

            <!-- Settings Dropdown -->
            <div class="hidden shrink-0 xl:flex xl:items-center xl:ms-4">
                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                                                {{-- aria-expanded pehle static 'false' tha — screen
                            reader hamesha menu ko band hi sunta
                            tha. Ab dropdown ki Alpine open state
                            se bound hai, hamburger ki tarah. --}}
                        <button aria-haspopup="true" :aria-expanded="open.toString()" class="inline-flex items-center gap-2 px-2 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-slate-600 bg-white hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 transition ease-in-out duration-150">
                                                        {{-- Uploaded photo ab top bar mein dikhti hai —
                                purana hard-coded single-initial span kabhi photo nahi dikhata tha. --}}
                            <x-profile-photo :photo="Auth::user()->photoUrl()" :name="Auth::user()->name" size="h-8 w-8" />
                                                        {{-- Name + role asal gap ke saath side by side
                                hain: pehle do bare <div> row mein bina gap ke
                                flex items the, jis se 'Haroon HaiderAdmin' render hota tha. --}}
                                                        {{-- Lamba display name bar ko 1280px se aage
                                stretch kar deta tha — name ab 220px
                                par truncate hota hai; avatar + role badge
                                poori tarah visible rehte hain. --}}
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
                                                {{-- Profile aur Change Password pehle ek hi
                            active rule (profile.*) share karte the, is
                            liye /profile par DONO blue hote the.
                            Ab kabhi dono nahi: Profile sirf profile
                            page par active hai, Change Password sirf
                            jab password section khula ho (?section=password —
                            fragment akela server tak kabhi nahi pahunchta,
                            is liye link mein query bhi hai;
                            #password anchor phir bhi scroll karke section
                            kholta hai). --}}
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
                                    onclick="event.preventDefault();
                                                this.closest('form').submit();">
                                {{ __('Log Out') }}
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            <!-- Hamburger -->
            <div class="-me-2 flex items-center xl:hidden">
                <button @click="open = ! open" :aria-expanded="open.toString()" aria-controls="responsive-menu" aria-label="Toggle navigation menu" class="inline-flex items-center justify-center p-2 rounded-md text-slate-600 hover:text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 focus:bg-slate-100 focus:text-slate-700 transition duration-150 ease-in-out">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Responsive Navigation Menu -->
    <div id="responsive-menu" :class="{'block': open, 'hidden': ! open}" class="hidden xl:hidden">
        <div class="pt-2 pb-3 space-y-1">
                        {{-- Mobile menu ki order desktop bar jaisi hai:
                Dashboard, Employees, My Record, Attendance, Corrections, Leaves, Reports,
                Notifications, phir desktop 'More' dropdown wale hi Setup
                / Leave / System groups — pehle My
                Record 14th number par tha, Daily top-level par
                tha, aur Setup ki order alag thi. --}}
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                {{ __('Dashboard') }}
            </x-responsive-nav-link>
            @can('view-department-employees')
                        {{-- Desktop wala hi double-active fix — employees.*
                employees.show ko bhi match karta tha. --}}
            <x-responsive-nav-link :href="route('employees.index')" :active="$employeesActive">
                {{ __('Employees') }}
            </x-responsive-nav-link>
            @endcan
                        {{-- My Record: unconditional, desktop link jaisa hi
                — purana @if(employee_id) unlinked logins ke liye
                is ko ghaib kar deta tha. --}}
            <x-responsive-nav-link :href="route('my-record')" :active="$myRecordActive">
                {{ __('My Record') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('punches.index')" :active="request()->routeIs('punches.*')">
                {{ __('Attendance') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('punch-corrections.index')" :active="request()->routeIs('punch-corrections.*')">
                {{ __('Corrections') }}
            </x-responsive-nav-link>
            <x-responsive-nav-link :href="route('leaves.index')" :active="request()->routeIs('leaves.*')">
                {{ __('Leaves') }}
            </x-responsive-nav-link>
            @can('view-reports')
            <x-responsive-nav-link :href="route('reports.monthly')" :active="request()->routeIs('reports.monthly')">
                {{ __('Reports') }}
            </x-responsive-nav-link>
            @endcan
                        {{-- Mobile Notifications link par khud koi table guard NAHI
                tha — sirf andar wala count badge guarded tha,
                is liye pre-migration install par link render ho jata
                tha aur us ka page 500 deta tha. Poora
                link ab gated hai, aur file ke top par
                ek dafa compute hua count reuse karta hai. --}}
            @if($hasNotifications)
            <x-responsive-nav-link :href="route('notifications.index')" :active="request()->routeIs('notifications.*')">
                {{ __('Notifications') }}
                @if($unreadCount > 0) {{-- Badge sirf tab dikhta hai jab unreadCount 0 se zyada ho — koi unread notification na ho to badge bilkul nahi dikhta. --}}
                    <span class="ml-1 inline-flex items-center justify-center rounded-full bg-sky-700 px-2 py-0.5 text-xs font-bold text-white">{{ $unreadCount }}</span>
                @endif
            </x-responsive-nav-link>
            @endif
            @canany(['manage-departments', 'manage-shifts', 'manage-devices', 'manage-employees'])
            <div class="px-4 pt-3 pb-1 text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('Setup') }}</div>
            @endcanany
            @can('manage-departments')
            <x-responsive-nav-link :href="route('departments.index')" :active="request()->routeIs('departments.*')">
                {{ __('Departments') }}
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
                        {{-- Device Settings, desktop jaisa hi —
                Setup ke neeche, Devices ke paas. --}}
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
                        {{-- Shift Changes: heading wale hi Leave group mein
                hai — mobile link pehle ungated tha aur
                heading se alag para tha (desktop is ko
                @if($moreLeave) ke andar rakhta hai). Controller list phir
                bhi per-user scope karta hai. --}}
            @canany(['view-leave-balances', 'view-holidays', 'view-leave-encashment'])
            <x-responsive-nav-link :href="route('shift-changes.index')" :active="request()->routeIs('shift-changes.*')">
                {{ __('Shift Changes') }}
            </x-responsive-nav-link>
            @endcanany
                        {{-- Year-End Encashment Leave group mein move hua
                (pehle Employees aur My Record ke beech
                tha) — mobile ab desktop More dropdown
                ki order mirror karta hai. --}}
            @can('view-leave-encashment')
            <x-responsive-nav-link :href="route('year-end-encashment.index')" :active="request()->routeIs('year-end-encashment.*')">
                {{ __('Year-End Encashment') }}
            </x-responsive-nav-link>
            @endcan
            @canany(['view-reports', 'manage-backups', 'view-audit-log', 'manage-email-settings', 'manage-auto-checkout', 'manage-overtime', 'file-overtime'])
            <div class="px-4 pt-3 pb-1 text-xs font-bold uppercase tracking-wider text-slate-600">{{ __('System') }}</div>
            @endcanany
            @can('view-reports')
            <x-responsive-nav-link :href="route('reports.daily')" :active="request()->routeIs('reports.daily')">
                {{ __('Daily Report') }}
            </x-responsive-nav-link>
            @endcan
                        {{-- Overtime Approvals, desktop jaisa hi — System
                ke neeche, Daily Report ke paas. --}}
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
                        {{-- Auto Check-Out Settings, desktop jaisa hi
                — admin-only, System ke neeche. --}}
            @can('manage-auto-checkout')
            <x-responsive-nav-link :href="route('auto-checkout-settings.index')" :active="request()->routeIs('auto-checkout-settings.*')">
                {{ __('Auto Check-Out') }}
            </x-responsive-nav-link>
            @endcan
        </div>

        <!-- Responsive Settings Options -->
        <div class="pt-4 pb-1 border-t border-slate-200">
            <div class="px-4 flex items-center gap-3">
                {{-- Photo mobile menu mein bhi hai, sirf desktop par nahi. --}}
                <x-profile-photo :photo="Auth::user()->photoUrl()" :name="Auth::user()->name" size="h-10 w-10" />
                <div class="min-w-0">
                    <div class="font-medium text-base text-slate-900 truncate">{{ Auth::user()->name }}</div>
                    <div class="font-medium text-sm text-slate-600 truncate">{{ Auth::user()->email }}</div>
                    <div class="mt-1"><span class="inline-flex items-center rounded-full bg-sky-100 px-2 py-0.5 text-xs font-bold leading-none text-sky-700 ring-1 ring-inset ring-sky-600/20">{{ ucfirst(str_replace('_', ' ', Auth::user()->effectiveRole())) }}</span></div>
                </div>
            </div>

            <div class="mt-3 space-y-1">
                                {{-- Desktop dropdown wali hi split —
                    Profile profile page par active hai,
                    Change Password sirf ?section=password ke saath. --}}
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
                            onclick="event.preventDefault();
                                        this.closest('form').submit();">
                        {{ __('Log Out') }}
                    </x-responsive-nav-link>
                </form>
            </div>
        </div>
    </div>
</nav>
