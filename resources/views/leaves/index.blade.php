<x-app-layout>
    {{-- Decide panel polish (Haroon, 2026-12-08): faisla panel mein hi hota hai, asal buttons se, aur har maloomat pehli nazar mein dikhti hai. Sirf layout badla hai, route aur validation wahi hain. --}}
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            Leaves
        </h1>
        <p class="mt-1 text-sm text-slate-600">Leave requests, balances and approvals.</p>
        <p class="mt-2 text-sm"><a href="{{ route('dashboard') }}" class="font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a></p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-3 py-3 sm:px-4 rounded-xl" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($noLinkedEmployee ?? false)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-3 sm:px-4 text-sm text-amber-700">
                    Your account is not linked to any employee record yet - your leaves will not appear here and your balance will show 0. Please ask an admin to link your account first.
                </div>
            @endif

            @can('manage-leave-balances')
            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">Leave Balances - {{ $year }}</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Remaining = entitled minus used (approved leaves).@if(($allBalancesTotal ?? 0) > ($allBalancesShown ?? 0))
                     Showing {{ $allBalancesShown }} of {{ $allBalancesTotal }} employees - use <a href="{{ route('leave-balances.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 font-semibold text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Leave Entitlements</a> for the full list.@endif</p>
                </div>
                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                <table class="min-w-full max-md:table-fixed max-md:[&_td]:[overflow-wrap:anywhere] max-md:[&_td_.rounded-full]:[overflow-wrap:normal] divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="max-md:w-[34%] px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                            <th scope="col" class="px-3 py-3 sm:px-4 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Casual Left</th>
                            <th scope="col" class="px-3 py-3 sm:px-4 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Earned Left</th>
                            <th scope="col" class="px-3 py-3 sm:px-4 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Sick Left</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($allBalances as $empId => $rows)
                            @php $emp = $rows->first()?->employee; @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="px-3 py-4 sm:px-4 font-semibold text-slate-900">@if($emp?->name){{ $emp->name }}
                                @else<span class="italic text-slate-500">Not set</span>
                                @endif</td>
                                <td class="px-3 py-4 sm:px-4 text-right tabular-nums text-slate-600">{{ ($rows->firstWhere('type', 'casual')?->remaining() ?? 0) }}<span class="hidden sm:inline"> left</span> of {{ $rows->firstWhere('type', 'casual')?->entitled ?? 0 }} <span class="hidden sm:inline"> entitled</span></td>
                                <td class="px-3 py-4 sm:px-4 text-right tabular-nums text-slate-600">{{ ($rows->firstWhere('type', 'earned')?->remaining() ?? 0) }}<span class="hidden sm:inline"> left</span> of {{ $rows->firstWhere('type', 'earned')?->entitled ?? 0 }} <span class="hidden sm:inline"> entitled</span></td>
                                <td class="px-3 py-4 sm:px-4 text-right tabular-nums text-slate-600">{{ ($rows->firstWhere('type', 'sick')?->remaining() ?? 0) }}<span class="hidden sm:inline"> left</span> of {{ $rows->firstWhere('type', 'sick')?->entitled ?? 0 }} <span class="hidden sm:inline"> entitled</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z" /></svg>
                                    </span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No balances yet</p>
                                    <p class="mt-1 text-sm text-slate-600">Ask an admin/IT to create the default balances. See the full list on the <a href="{{ route('leave-balances.index') }}" class="font-semibold text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Leave Entitlements</a> page.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </section>
            @else
            <section class="rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">My Leave Balance - {{ $year }}</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Remaining = entitled minus approved. Pending requests hold their days until decided.</p>
                </div>
                <div class="grid grid-cols-1 gap-4 px-6 py-5 sm:grid-cols-3">
                    @foreach(['casual' => 'Casual', 'earned' => 'Earned', 'sick' => 'Sick'] as $type => $label)
                        @php
                            $b = $myBalances[$type] ?? null;
                            $entitled = $b ? (float) $b->entitled : 0;
                            $approved = $b ? (float) $b->used : 0;
                            $remaining = $b ? (float) $b->remaining() : $entitled;
                            $fmt = fn ($v) => rtrim(rtrim(number_format($v, 1), '0'), '.');
                            $pct = $entitled > 0 ? (int) round($remaining / $entitled * 100) : 0;
                        @endphp
                        <div class="rounded-xl bg-slate-50 px-3 py-4 sm:px-4 ring-1 ring-inset ring-slate-200">
                            <div class="flex items-baseline justify-between gap-2">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">{{ $label }} Leaves</p>
                                <p class="text-xs font-semibold text-sky-700">{{ $fmt($approved) }} days approved</p>
                            </div>
                            <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $fmt($remaining) }} <span class="text-base font-semibold text-slate-600">days left</span></p>
                            <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Remaining {{ $label }} leaves"><div class="h-full rounded-full bg-sky-600" style="width: {{ $pct }}%"></div></div>
                            {{-- Balance card (Haroon, 2026-12-07): har figure sirf ek dafa dikhta hai, approved upar, entitled aur reserved neeche ek line mein. Reserved ki tafseel sirf header mein hai, har card mein dohrai nahi jati. Yeh sirf dikhane ka tareeqa saaf karta hai, balance ka hisaab nahi badalta. --}}
                            <p class="mt-2 text-xs text-slate-600">of {{ $fmt($entitled) }} entitled &middot; {{ $fmt($myPendingByType[$type] ?? 0) }} reserved</p>
                        </div>
                    @endforeach
                </div>
            </section>
            @endcan

            {{-- Two-step approval (2026-12-04, P0-2): HR/admin final
                 queue - head-approved leaves awaiting final approval.
                 A SEPARATE section, never mixed into plain pending. A
                 department manager never sees this section (their step
                 is done once a leave is head-approved). --}}
            @if($showFinalQueue ?? false)
            <section class="overflow-hidden rounded-xl border border-sky-200 bg-white shadow-sm">
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">Awaiting final approval</h3>
                        <p class="mt-0.5 text-sm text-slate-600">{{ $headApprovedCount ?? 0 }} leave(s) already approved by the Department Head - HR final approval consumes the balance days.</p>
                    </div>
                    <a href="{{ route('leaves.index', ['status' => 'head_approved']) }}" class="inline-flex min-h-11 shrink-0 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">All awaiting &rarr;</a>
                </div>
                <ul class="divide-y divide-slate-100">
                    {{-- Self-decision fix (follow-up to item (a)): the Final
                         Approve button below must never be offered on the
                         approver's own leave - blockSelfDecision() 403s
                         the POST, but the button itself was still shown.
                         Actor id, computed once: controller-passed
                         $actorEmployeeId (already email-resolved) when
                         present and > 0, else the linked
                         users.employee_id, else the employee record
                         matching the login email. Int-cast comparison,
                         same as the table rows below (PostgreSQL
                         returns ids as strings). --}}
                    @php
                        $queueActorId = (int) ($actorEmployeeId ?? 0);
                        if ($queueActorId <= 0) {
                            $queueActorId = (int) (auth()->user()->employee_id ?? (\App\Models\Employee::where('email', auth()->user()->email ?? '')->value('id') ?? 0));
                        }
                    @endphp
                    @forelse($headApprovedLeaves ?? [] as $l)
                        <li class="px-6 py-4">
                            @php $isQueueOwner = $queueActorId > 0 && $queueActorId === (int) $l->employee_id; @endphp
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-slate-900">@if($l->employee?->name){{ $l->employee->name }}
                                    @else<span class="italic text-slate-500">Not set</span>
                                    @endif
                                     <span class="font-normal text-slate-600">(@if($l->employee?->employee_id){{ $l->employee->employee_id }}
                                    @else<span class="italic text-slate-500">Not set</span>
                                    @endif &middot; 
                                    @if($l->employee?->department?->name){{ $l->employee->department->name }}
                                    @else<span class="italic text-slate-500">Not set</span>
                                    @endif)</span></p>
                                    <p class="mt-0.5 text-sm text-slate-600">{{ ucfirst($l->type) }} @if($l->half_day)<span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day{{ $l->half_period === 'first_half' ? ' - First half' : ($l->half_period === 'second_half' ? ' - Second half' : '') }}</span>
                                    @endif &middot; {{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} &ndash; {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }} &middot; Head approved by 
                                    @if($l->headDecidedBy?->name ?? $l->decidedBy?->name){{ $l->headDecidedBy?->name ?? $l->decidedBy?->name }}
                                    @else<span class="italic text-slate-500">Not set</span>
                                    @endif
                                    @if($l->head_decided_at ?? $l->decided_at)
                                     {{ \Carbon\Carbon::parse($l->head_decided_at ?? $l->decided_at)->format('d M Y, h:i A') }}@endif</p>
                                </div>
                                <span class="inline-flex shrink-0 items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Head approved - awaiting HR</span>
                            </div>
                            @can('final-approve-leaves')
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                @if(! $isQueueOwner)
                                <form method="POST" action="{{ route('leaves.final-approve', $l) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    <input id="queue-final-approve-note-{{ $l->id }}" type="text" name="decision_note" placeholder="Note (optional)" aria-label="Final approval note" class="w-full rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 sm:w-56 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="queue-final-approve-note-{{ $l->id }}-error" @enderror>
                                    <x-input-error id="queue-final-approve-note-{{ $l->id }}-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Final Approve</button>
                                </form>
                                @endif
                                <form method="POST" action="{{ route('leaves.reject', $l) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    <input id="queue-reject-note-{{ $l->id }}" type="text" name="decision_note" required placeholder="Rejection reason (required)" aria-label="Rejection reason" class="w-full rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 sm:w-56 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="queue-reject-note-{{ $l->id }}-error" @enderror>
                                    <x-input-error id="queue-reject-note-{{ $l->id }}-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                                    <x-danger-button>Reject</x-danger-button>
                                </form>
                            </div>
                            @endcan
                        </li>
                    @empty
                        <li class="px-6 py-8 text-center">
                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 01-1.043 3.296 3.745 3.745 0 01-3.296 1.043A3.745 3.745 0 0112 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 01-3.296-1.043 3.745 3.745 0 01-1.043-3.296A3.745 3.745 0 013 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 011.043-3.296 3.746 3.746 0 013.296-1.043A3.746 3.746 0 0112 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 013.296 1.043 3.746 3.746 0 011.043 3.296A3.745 3.745 0 0121 12z" /></svg>
                            </span>
                            <p class="mt-3 text-sm font-semibold text-slate-900">No leaves awaiting final approval</p>
                            <p class="mt-1 text-sm text-slate-600">Leaves approved by a Department Head will appear here for HR final approval.</p>
                        </li>
                    @endforelse
                </ul>
            </section>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                    <form method="GET" action="{{ route('leaves.index') }}" class="flex flex-wrap gap-2">
                        <label for="status" class="sr-only">Filter by status</label>
                        <select id="status" name="status" aria-label="Filter leaves by status" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11">
                            <option value="">All statuses</option>
                            @foreach (['pending' => 'Pending', 'head_approved' => 'Awaiting final approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'] as $value => $label)
                                <option value="{{ $value }}" {{ $status == $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        {{-- D4: employee filter (punches wala datalist pattern - code likho, naam suggest hota hai) + date filter (us din par chhutti wali leaves). --}}
                        @if($canApprove || auth()->user()->isDepartmentManager() || auth()->user()->hasActiveDelegation())
                        <div>
                            <label for="filter_employee_id" class="sr-only">Filter by employee</label>
                            <input id="filter_employee_id" type="text" name="employee_id" value="{{ $filterEmployeeCode ?? '' }}" placeholder="Employee ID..." list="filter-leave-employee-ids" aria-label="Filter by employee ID" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm w-full sm:w-48 min-h-11">
                            <datalist id="filter-leave-employee-ids">
                                @foreach ($filterEmployees as $emp)
                                    <option value="{{ $emp->employee_id }}">{{ $emp->name }}</option>
                                @endforeach
                            </datalist>
                        </div>
                        @endif
                        <div>
                            <label for="filter_date" class="sr-only">Filter by date</label>
                            <input id="filter_date" type="date" name="date" value="{{ $filterDate ?? '' }}" aria-label="Filter by date" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11">
                        </div>
                        <x-primary-button>Filter</x-primary-button>
                        @if ($status || ($filterEmployeeCode ?? null) || ($filterDate ?? null))
                            <a href="{{ route('leaves.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                        @endif
                    </form>
                    @can('manage-leave-balances')
                        <a href="{{ route('leave-balances.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Leave Entitlements</a>
                    @endcan
                    @if($noLinkedEmployee ?? false)
                        {{-- Round 4 P0 #6: unlinked account - the button must not
                             work, or store() just errors after the click. --}}
                        <span class="inline-flex min-h-11 items-center justify-center rounded-lg bg-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 shadow-sm cursor-not-allowed" aria-disabled="true" title="Please ask an admin to link your account first">+ Apply Leave</span>
                    @else
                        <a href="{{ route('leaves.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">+ Apply Leave</a>
                    @endif
                </div>

                <div class="overflow-x-auto">
                <table class="min-w-full max-md:table-fixed max-md:[&_td]:[overflow-wrap:anywhere] max-md:[&_td_.rounded-full]:[overflow-wrap:normal] divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="max-md:w-[34%] px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                            <th scope="col" class="max-md:w-[28%] px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Leave</th>
                            <th scope="col" class="hidden md:table-cell px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Reason</th>
                            <th scope="col" class="hidden md:table-cell px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Decision</th>
                            <th scope="col" class="px-3 py-3 sm:px-4 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    @forelse($leaves as $l)
                        {{-- Round 5 fix (same type family as live-test failure #1):
                             owner checks compared the raw employee_id values with
                             === - on PostgreSQL PDO returns them as strings while
                             the session value stays int, so "own leave" checks
                             silently failed (own reason redacted, own Approve
                             buttons shown). One int-cast comparison per row,
                             reused by every check below. --}}
                        @php $isOwner = (int) ($actorEmployeeId ?? (auth()->user()->employee_id ?? 0)) === (int) $l->employee_id; @endphp
                        {{-- Decide panel (Haroon, 2026-12-07): har leave ki
                             apni tbody hai jis par Alpine ka open state hai,
                             is liye Decide button sirf usi row ka panel
                             kholta hai. $decidable sirf un rows par true
                             hota hai jin ka faisla dekhne wala kar sakta
                             hai, baaki rows par panel banta hi nahi. --}}
                        @php
                            $canDecideLeave = auth()->user()->can('approve-leaves') && $l->status === 'pending' && ! $isOwner;
                            $canFinalDecideLeave = auth()->user()->can('final-approve-leaves') && $l->status === 'head_approved' && ! $isOwner;
                            $decidable = $canDecideLeave || $canFinalDecideLeave;
                        @endphp
                        <tbody x-data="{ open: {{ ($decideId ?? 0) === (int) $l->id ? 'true' : 'false' }} }" class="divide-y divide-slate-100 bg-white">
                        <tr class="hover:bg-slate-50">
                                <td class="px-3 py-3 sm:px-4">
                                    <p class="font-semibold text-slate-900">@if($l->employee?->name){{ $l->employee->name }}
                                    @else<span class="italic text-slate-500">Not set</span>
                                    @endif</p>
                                    <p class="text-xs text-slate-600">ID @if($l->employee?->employee_id){{ $l->employee->employee_id }}
                                    @else<span class="italic text-slate-500">Not set</span>
                                    @endif</p>
                                
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ ((auth()->user()->isAdmin() || auth()->user()->isHr()) || $isOwner || $canDecideLeave) ? ($l->reason ?? '-') : '[hidden - visible only to HR/admin and the leave owner]' }}</span>
                                </td>
                                {{-- Leave (2026-12-07, Haroon): type aur dates ek hi
                                     column mein, Type, From aur To teen alag columns
                                     table ko chaura karke card se bahar dhakel dete the.
                                     Half day par sirf ek date dikhti hai. --}}
                                <td class="px-3 py-3 sm:px-4">
                                    <p class="font-semibold text-slate-900">{{ ucfirst($l->type) }}@if($l->half_day) <span class="inline-flex items-center rounded-full bg-sky-50 px-2 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Half Day{{ $l->half_period === 'first_half' ? ' (First half)' : ($l->half_period === 'second_half' ? ' (Second half)' : '') }}</span>
                                    @endif</p>
                                    <p class="text-xs text-slate-600">@if(\Carbon\Carbon::parse($l->from_date)->toDateString() === \Carbon\Carbon::parse($l->to_date)->toDateString()){{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }}@else{{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} - {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}@endif</p>
                                
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ ucfirst(str_replace('_', ' ', $l->status)) }}</span>
                                </td>
                                {{-- Item 17: leave reason is health information (same
                                     rule as AuditLog::record masking), shown only
                                     to admin/HR and to the leave owner;
                                     department managers see [redacted].
                                     Deciding manager (Haroon, 2026-12-07): manager
                                     ki final approval isi list par hoti hai, is
                                     liye pending leave ki reason us ko dikhti hai
                                     jis ka faisla us ke haath mein hai, warna woh
                                     andhe mein approve karta. Toggle OFF ho to
                                     gate false hota hai aur reason phir chhupi
                                     rehti hai; decided leave ki reason nahi
                                     dikhti. Yeh sirf dekhne ka rule hai, approve
                                     ka haq nahi badalta. --}}
                                <td class="break-words hidden md:table-cell px-3 py-3 sm:px-4 text-slate-600">@if((auth()->user()->isAdmin() || auth()->user()->isHr()) || $isOwner || $canDecideLeave)
                                @if($l->reason){{ $l->reason }}
                                @else<span class="italic text-slate-500">-</span>
                                @endif
                                @else [hidden - visible only to HR/admin and the leave owner]
                                @endif</td>
                                {{-- Decision (2026-12-07, Haroon): naya layout, Status
                                     aur Decided By ab ek hi column hain. Upar badge (state),
                                     neeche ek short line (kisne, kab). Har state ki sirf
                                     apni line dikhti hai. Decision note ka masking waisa hi
                                     hai jaisa pehle tha (Item 17), yahan sirf layout badla hai. --}}
                                <td class="hidden md:table-cell px-3 py-3 sm:px-4">
                                    @if($l->status === 'cancelled')
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Cancelled</span>
                                        @if($l->decidedBy)
                                            <p class="mt-1 text-sm font-semibold text-slate-900">By {{ $l->decidedBy->name }}</p>
                                        @endif
                                        @if($l->decided_at)
                                            <p class="text-xs text-slate-600">{{ \Carbon\Carbon::parse($l->decided_at)->format('d M Y, h:i A') }}</p>
                                        @endif
                                    @elseif($l->status === 'pending')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Pending</span>
                                        <p class="mt-1 text-sm font-semibold text-slate-900">Awaiting decision</p>
                                    @elseif($l->status === 'head_approved')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20"><span class="h-1.5 w-1.5 rounded-full bg-sky-500"></span>Head approved · Awaiting HR</span>
                                        @if($l->headDecidedBy)
                                            <p class="mt-1 text-sm font-semibold text-slate-900">By {{ $l->headDecidedBy->name }}</p>
                                        @endif
                                        @if($l->head_decided_at)
                                            <p class="text-xs text-slate-600">{{ \Carbon\Carbon::parse($l->head_decided_at)->format('d M Y, h:i A') }}</p>
                                        @endif
                                    @elseif($l->status === 'approved')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Approved</span>
                                        @if($l->decidedBy)
                                            <p class="mt-1 text-sm font-semibold text-slate-900">By {{ $l->decidedBy->name }}</p>
                                        @endif
                                        @if($l->decided_at)
                                            <p class="text-xs text-slate-600">{{ \Carbon\Carbon::parse($l->decided_at)->format('d M Y, h:i A') }}</p>
                                        @endif
                                    @elseif($l->status === 'rejected')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30"><span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>Rejected</span>
                                        @if($l->decidedBy)
                                            <p class="mt-1 text-sm font-semibold text-slate-900">By {{ $l->decidedBy->name }}</p>
                                        @endif
                                        @if($l->decided_at)
                                            <p class="text-xs text-slate-600">{{ \Carbon\Carbon::parse($l->decided_at)->format('d M Y, h:i A') }}</p>
                                        @endif
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700 ring-1 ring-inset ring-slate-300">{{ $l->status }}</span>
                                    @endif
                                    @if($l->decision_note)
                                        {{-- Item 17: decision note masked for department
                                             managers, same as the reason above. --}}
                                        <p class="mt-1 text-xs text-slate-600">@if((auth()->user()->isAdmin() || auth()->user()->isHr()) || $isOwner){{ $l->decision_note }}
                                        @else [hidden - visible only to HR/admin and the leave owner]
                                        @endif</p>
                                    @endif
                                </td>
                                <td class="px-3 py-3 sm:px-4 text-right align-top">
                                    {{-- Round 6: Approve/Reject are never shown on your own
                                         leave - blockSelfDecision() 403s them server-side,
                                         so the buttons only ever failed. --}}
                                    @if($decidable)
                                        {{-- Decide button: sirf usi row ka panel
                                             kholta hai, faisla panel mein hota
                                             hai, is cell mein nahi. --}}
                                        <x-primary-button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'" class="gap-1">Decide <svg class="h-3.5 w-3.5 transition-transform" :class="{ 'rotate-180': open }" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg></x-primary-button>
                                    @endif
                                    {{-- Two-step approval (2026-12-04, P0-2): Final Approve /
                                         Reject on a head-approved leave - HR/admin only. A
                                         Department Head never sees these buttons (Gate
                                         'final-approve-leaves' excludes them, and the server
                                         403s a direct request). --}}
                                    {{-- Final Approve/Reject ab panel row mein hain,
                                         is cell mein nahi (Decide button dekho). --}}
                                    {{-- Round 6 (Panel Round 5, Dept Manager note): a department
                                         manager is view + decide only and may never edit a
                                         colleague's leave (LeaveController::authorizeLeaveEdit
                                         403s it) - the Edit link no longer offers it. A
                                         manager may still edit their OWN pending leave. --}}
                                    {{-- Role Testing Round 4 (F-R4-1, 2026-12-04): an approver
                                         (admin/HR) must not be offered Edit on their OWN decided
                                         leave - LeaveController::edit() 403s exactly that case
                                         ("You cannot edit your own decided leave"). The extra
                                         condition mirrors the server guard; the guard itself
                                         is correct and unchanged. A colleague's approved leave
                                         still offers Edit (admin date correction); own pending
                                         still offers Edit via the second clause. --}}
                                    {{-- Round 6 P2: read-only detail - every leave can be
                                         viewed, even a decided one whose edit form 403s. --}}
                                    <a href="{{ route('leaves.show', $l) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-700 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View</a>
                                    @if(((($canApprove ?? ($isAdmin ?? false)) && ! auth()->user()->isDepartmentManager()) && ! in_array($l->status, ['rejected', 'cancelled'], true) && ! ($isOwner && $l->status !== 'pending')) || ($isOwner && $l->status === 'pending'))
                                    <a href="{{ route('leaves.edit', $l) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-700 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Edit</a>
                                    @endif
                                    {{-- Master Report 7 (Team 1 P1-3): the owner
                                         CAN delete their own PENDING leave -
                                         LeaveController::destroy() allows
                                         owner-or-admin on pending (test
                                         LeaveBusinessLogicTest #owner-delete
                                         asserts it), but the list offered no
                                         Delete button, so owners could only
                                         Cancel. Delete stays an admin clean-up
                                         for decided (rejected/cancelled)
                                         leaves of OTHERS, where Cancel cannot
                                         apply. (The old comment here said a
                                         pending leave shows only Cancel -
                                         that was the bug.) --}}
                                    @if(($isOwner && $l->status === 'pending') || (($isAdmin ?? false) && ! $isOwner && in_array($l->status, ['rejected', 'cancelled'], true)))
                                    <form method="POST" action="{{ route('leaves.destroy', $l) }}" class="inline" data-confirm="Delete {{ ucfirst($l->type) }} leave of {{ $l->employee?->name }} ({{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} – {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }})? This cannot be undone.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Delete</button>
                                    </form>
                                    @endif
                                    {{-- Two-step approval (2026-12-04): a head-approved leave
                                         cancels like a pending one - nothing was consumed yet. --}}
                                    @if(in_array($l->status, ['pending', 'head_approved'], true) && ($isOwner || auth()->user()->can('approve-leaves')))
                                    <form method="POST" action="{{ route('leaves.cancel', $l) }}" class="inline" data-confirm="Cancel this leave request?">
                                        @csrf
                                        <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 text-slate-600 hover:text-slate-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Cancel</button>
                                    </form>
                                    @endif
                                    {{-- Round 4 P0 #3: approved leave Cancel - admin only, never the owner (server blocks self-cancel too). Decision note is mandatory. --}}
                                    @if($l->status === 'approved' && auth()->user()->can('approve-leaves') && ! $isOwner)
                                    <form method="POST" action="{{ route('leaves.cancel', $l) }}" class="inline" data-confirm="Cancel this APPROVED leave? Balance days will be released.">
                                        @csrf
                                        <input id="cancel-note-{{ $l->id }}" type="text" name="decision_note" required maxlength="1000" placeholder="Cancel reason (required)" aria-label="Cancel reason for {{ $l->employee?->name }}" class="w-full max-w-40 sm:w-40 rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 py-2 px-3 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="cancel-note-{{ $l->id }}-error" @enderror>
                                        <x-input-error id="cancel-note-{{ $l->id }}-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                                        <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 text-slate-600 hover:text-slate-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Cancel</button>
                                    </form>
                                    @endif
                                </td>
                            </tr>
                            @if($decidable)
                            {{-- Decide panel (Haroon, 2026-12-07): faisla is
                                 poori chaudai wali row mein hota hai, table
                                 ke aakhri cell mein ghusa hua nahi. Approve
                                 aur Reject alag alag forms hain, route aur
                                 validation wahi hain. Bina JavaScript ke
                                 panel khula rehta hai (directory accordion
                                 wala fallback), is liye kuch chhupta nahi. --}}
                            <tr :class="{ 'hidden': ! open }">
                                <td colspan="5" class="bg-slate-50 px-3 py-4 sm:px-4">
                                    <p class="text-sm font-semibold text-slate-900">Decide: @if($l->employee?->name){{ $l->employee->name }}@else<span class="italic text-slate-500">Not set</span>@endif, {{ ucfirst($l->type) }} leave</p>
                                    <div class="mt-3 flex flex-col gap-4 sm:flex-row sm:gap-8">
                                        @if($canDecideLeave)
                                        <form method="POST" action="{{ route('leaves.approve', $l) }}" class="flex flex-col gap-1">
                                            @csrf
                                            <label for="approve-note-{{ $l->id }}" class="text-xs font-semibold text-slate-700">Approval note</label>
                                            <span class="flex flex-wrap items-center gap-2">
                                                <input id="approve-note-{{ $l->id }}" type="text" name="decision_note" placeholder="Note (optional)" maxlength="1000" aria-label="Approval note for {{ $l->employee?->name }}" class="w-full rounded-lg sm:w-56 border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 py-2 px-3 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="approve-note-{{ $l->id }}-error" @enderror>
                                                <x-input-error id="approve-note-{{ $l->id }}-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                                                <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Approve</button>
                                            </span>
                                        </form>
                                        <form method="POST" action="{{ route('leaves.reject', $l) }}" class="flex flex-col gap-1">
                                            @csrf
                                            <label for="reject-note-{{ $l->id }}" class="text-xs font-semibold text-slate-700">Rejection reason</label>
                                            <span class="flex flex-wrap items-center gap-2">
                                                <input id="reject-note-{{ $l->id }}" type="text" name="decision_note" placeholder="Reason (required)" required aria-label="Rejection reason for {{ $l->employee?->name }}" class="w-full rounded-lg sm:w-56 border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 py-2 px-3 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="reject-note-{{ $l->id }}-error" @enderror>
                                                <x-input-error id="reject-note-{{ $l->id }}-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                                                <x-danger-button>Reject</x-danger-button>
                                            </span>
                                        </form>
                                        @elseif($canFinalDecideLeave)
                                        <form method="POST" action="{{ route('leaves.final-approve', $l) }}" class="flex flex-col gap-1">
                                            @csrf
                                            <label for="final-approve-note-{{ $l->id }}" class="text-xs font-semibold text-slate-700">Approval note</label>
                                            <span class="flex flex-wrap items-center gap-2">
                                                <input id="final-approve-note-{{ $l->id }}" type="text" name="decision_note" placeholder="Note (optional)" maxlength="1000" aria-label="Final approval note for {{ $l->employee?->name }}" class="w-full rounded-lg sm:w-56 border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 py-2 px-3 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="final-approve-note-{{ $l->id }}-error" @enderror>
                                                <x-input-error id="final-approve-note-{{ $l->id }}-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                                                <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Final Approve</button>
                                            </span>
                                        </form>
                                        <form method="POST" action="{{ route('leaves.reject', $l) }}" class="flex flex-col gap-1">
                                            @csrf
                                            <label for="final-reject-note-{{ $l->id }}" class="text-xs font-semibold text-slate-700">Rejection reason</label>
                                            <span class="flex flex-wrap items-center gap-2">
                                                <input id="final-reject-note-{{ $l->id }}" type="text" name="decision_note" placeholder="Reason (required)" required aria-label="Rejection reason for {{ $l->employee?->name }}" class="w-full rounded-lg sm:w-56 border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 py-2 px-3 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="final-reject-note-{{ $l->id }}-error" @enderror>
                                                <x-input-error id="final-reject-note-{{ $l->id }}-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                                                <x-danger-button>Reject</x-danger-button>
                                            </span>
                                        </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            @endif
                        </tbody>
                        @empty
                        <tbody class="divide-y divide-slate-100 bg-white">
                            <tr>
                                <td colspan="5" class="px-4 py-12 text-center">
                                    @if($status)
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No leaves with this status</p>
                                        <p class="mt-1 text-sm text-slate-600">Try a different status filter or clear the filter.</p>
                                    @else
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No leaves yet</p>
                                        <p class="mt-1 text-sm text-slate-600">Leave requests will appear here once submitted.</p>
                                        @if($noLinkedEmployee ?? false)
                                            <span class="mt-4 inline-flex min-h-11 items-center justify-center rounded-lg bg-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 shadow-sm cursor-not-allowed" aria-disabled="true" title="Please ask an admin to link your account first">Apply Leave</span>
                                            <p class="mt-2 text-sm text-amber-700">Not linked to an employee record yet. Ask an admin to link it.</p>
                                        @else
                                            <a href="{{ route('leaves.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Apply Leave</a>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        </tbody>
                        @endforelse
                </table>
                </div>

                <div class="mt-4">
                    {{ $leaves->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
