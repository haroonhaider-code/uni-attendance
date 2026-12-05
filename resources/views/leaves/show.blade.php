{{-- leaves/show.blade.php — read-only leave detail. Pehle GET /leaves/{id}
    edit() par redirect karta tha, jo decided leave
    ke owner ko 403 deta tha — is
    liye decided leave ka koi view hi nahi
    tha. Ye page sab kuch dikhata hai, kuch
    edit nahi karta; editing leaves.edit par rehti hai. --}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">{{ ucfirst($leave->type) }} Leave — {{ $leave->employee?->name ?? '—' }}</h2>
                <p class="mt-1 text-sm text-slate-600">Read-only detail. To change a pending leave, use Edit.</p>
            </div>
            <div class="flex gap-2">
                {{-- Edit gate leaves/index jaisa hi hai — approver (DM nahi) sirf non-final leave edit kar sakta hai jo us ki apni decided leave na ho; owner sirf apni PENDING leave edit kar sakta hai. Asal faisla server guard (LeaveController::edit) karta hai; ye sirf woh link nahi dikhata jo 403 dega. --}}
                @php $showIsOwner = $isOwner ?? false; $showCanApprove = auth()->user()?->can('approve-leaves') ?? false; @endphp
                @if((($showCanApprove && ! auth()->user()->isDepartmentManager()) && ! in_array($leave->status, ['rejected', 'cancelled'], true) && ! ($showIsOwner && $leave->status !== 'pending')) || ($showIsOwner && $leave->status === 'pending'))
                <a href="{{ route('leaves.edit', $leave) }}" class="inline-flex items-center rounded-lg bg-sky-700 px-3.5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Edit</a>
                @endif
                <a href="{{ route('leaves.index') }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">&larr; Back to Leaves</a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4 flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-lg font-semibold text-slate-900">Leave details</h3>
                    @if($leave->status === 'pending') {{-- Status badge — status ke hisaab se rang: pending amber, head_approved sky, approved emerald, rejected red, baqi (cancelled) slate. --}}
                        <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700">Pending</span>
                    @elseif($leave->status === 'head_approved')
                        <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700">Head approved — awaiting HR</span>
                    @elseif($leave->status === 'approved')
                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">Approved</span>
                    @elseif($leave->status === 'rejected')
                        <span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700">Rejected</span>
                    @else
                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">Cancelled</span>
                    @endif
                </div>
                <dl class="grid grid-cols-1 gap-x-8 gap-y-4 px-6 py-5 sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</dt><dd class="mt-0.5 text-sm font-semibold text-slate-900">{{ $leave->employee?->name ?? '—' }} @if($leave->employee)<span class="font-normal text-slate-600">(ID {{ $leave->employee->employee_id }})</span>@endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Type</dt><dd class="mt-0.5 text-sm text-slate-900">{{ ucfirst($leave->type) }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">From</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $leave->from_date ? \Carbon\Carbon::parse($leave->from_date)->format('d M Y') : '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">To</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $leave->to_date ? \Carbon\Carbon::parse($leave->to_date)->format('d M Y') : '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Half day</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->half_day) Yes — {{ $leave->half_period === 'first_half' ? 'First half (morning)' : ($leave->half_period === 'second_half' ? 'Second half (afternoon)' : '—') }} @else No @endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Decided by</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $leave->decidedBy?->name ?? '—' }} @if($leave->decided_at) &middot; {{ \Carbon\Carbon::parse($leave->decided_at)->format('d M Y, h:i A') }} @endif</dd></div>
                                        {{-- Head approver head_decided_* mein mehfooz rehta hai — finalApprove() decided_by
                        ko overwrite kar deta hai, is liye ye row hi
                        woh wahid jagah hai jahan pehle step ka approver baad
                        mein bhi nazar aata hai. Jab bhi head approval hui
                        ho, kisi bhi baad wale status par dikhta hai. --}}
                    @if($leave->head_decided_by)
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Head approved by</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $leave->headDecidedBy?->name ?? '—' }} @if($leave->head_decided_at) &middot; {{ \Carbon\Carbon::parse($leave->head_decided_at)->format('d M Y, h:i A') }} @endif</dd></div>
                    @endif
                    @if($leave->head_decision_note)
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Head approval note</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $leave->head_decision_note }}</dd></div>
                    @endif
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Reason</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $leave->reason ?: '—' }}</dd></div>
                    @if($leave->decision_note)
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">{{ $leave->status === 'rejected' ? 'Rejection reason' : ($leave->status === 'cancelled' ? 'Cancellation reason' : 'Decision note') }}</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $leave->decision_note }}</dd></div>
                    @endif
                                        {{-- Two-step approval: head-approved leave abhi FINAL approve nahi
                        hui — balance ke din sirf reserve hain,
                        jab tak HR final approve na kar de. --}}
                    @if($leave->status === 'head_approved')
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Final approval</dt><dd class="mt-0.5 text-sm text-slate-900">Approved by the Department Head — awaiting HR final approval. Balance days are reserved, not yet used.</dd></div>
                    @endif
                </dl>
            </div>
        </div>
    </div>
</x-app-layout>
