{{--
    leaves/show.blade.php — read-only leave detail (Round 6 P2).
    GET /leaves/{id} used to redirect to edit(), which 403s the owner
    of a decided leave — so a decided leave had no view at all. This
    page shows everything, edits nothing; editing stays on leaves.edit.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">{{ ucfirst($leave->type) }} Leave — @if($leave->employee?->name){{ $leave->employee->name }}
                @else<span class="italic text-slate-400">Not set</span>
                @endif</h2>
                <p class="mt-1 text-sm text-slate-600">Read-only detail.@if($leave->status === 'pending') To change a pending leave, use Edit.@elseif($leave->status === 'head_approved') Head approved — awaiting HR final approval. To change it, use Edit.@else This leave is decided — it can no longer be edited.@endif</p>
            </div>
            <div class="flex gap-2">
                {{-- Master Report 10: same Edit gate as leaves/index — an approver (not a DM) may edit a non-final leave that is not their own decided one; the owner may edit only their own PENDING leave. The server guard (LeaveController::edit) still decides; this only stops offering a link that 403s. --}}
                @php $showIsOwner = $isOwner ?? false; $showCanApprove = auth()->user()?->can('approve-leaves') ?? false; @endphp
                @if(in_array($leave->status, ['pending', 'head_approved'], true))
                <a href="{{ route('leaves.index', ['status' => $leave->status, 'decide' => $leave->id]) }}" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-sky-700 shadow-sm ring-1 ring-inset ring-sky-300 hover:bg-sky-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Decide this leave</a>
                @endif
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
                    @if($leave->status === 'pending')
                        <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Pending</span>
                    @elseif($leave->status === 'head_approved')
                        <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Head approved — awaiting HR</span>
                    @elseif($leave->status === 'approved')
                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Approved</span>
                    @elseif($leave->status === 'rejected')
                        <span class="inline-flex items-center rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30">Rejected</span>
                    @else
                        <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Cancelled</span>
                    @endif
                </div>
                <dl class="grid grid-cols-1 gap-x-8 gap-y-4 px-6 py-5 sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</dt><dd class="mt-0.5 text-sm font-semibold text-slate-900">@if($leave->employee?->name){{ $leave->employee->name }}
                    @else<span class="italic text-slate-400">Not set</span>
                    @endif 
                    @if($leave->employee)<span class="font-normal text-slate-600">(ID {{ $leave->employee->employee_id }})</span>
                    @endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Type</dt><dd class="mt-0.5 text-sm text-slate-900">{{ ucfirst($leave->type) }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">From</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->from_date){{ \Carbon\Carbon::parse($leave->from_date)->format('d M Y') }}
                    @else<span class="italic text-slate-400">Not set</span>
                    @endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">To</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->to_date){{ \Carbon\Carbon::parse($leave->to_date)->format('d M Y') }}
                    @else<span class="italic text-slate-400">Not set</span>
                    @endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Half day</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->half_day) Yes — 
                    @if($leave->half_period === 'first_half')First half (morning)
                    @elseif($leave->half_period === 'second_half')Second half (afternoon)
                    @else<span class="italic text-slate-400">Not set</span>
                    @endif 
                    @else No 
                    @endif</dd></div>
                    {{-- Decided by: on an approved leave this is the HR final
                         approver (step 2). On a head-approved leave the
                         decider IS the Head (step 1) — finalApprove()
                         overwrites it only at the final step — and on a
                         rejected leave it may be either step, so only the
                         approved case gets the step-2 label. --}}
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">@if($leave->status === 'approved')Step 2 — Final approval (HR)@else Decided by @endif</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->decidedBy?->name){{ $leave->decidedBy->name }}
                    @else<span class="italic text-slate-400">Not set</span>
                    @endif 
                    @if($leave->decided_at) &middot; {{ \Carbon\Carbon::parse($leave->decided_at)->format('d M Y, h:i A') }} 
                    @endif</dd></div>
                    {{-- Master Report 8 P1: the head approver is kept in
                         head_decided_* — finalApprove() overwrites
                         decided_by, so this row is the only place the
                         first-step approver survives. Shown whenever a
                         head approval happened, at any later status. --}}
                    @if($leave->head_decided_by)
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Step 1 — Head approval</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->headDecidedBy?->name){{ $leave->headDecidedBy->name }}
                    @else<span class="italic text-slate-400">Not set</span>
                    @endif 
                    @if($leave->head_decided_at) &middot; {{ \Carbon\Carbon::parse($leave->head_decided_at)->format('d M Y, h:i A') }} 
                    @endif</dd></div>
                    @endif
                    @if($leave->head_decision_note)
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Head approval note</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $leave->head_decision_note }}</dd></div>
                    @endif
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Reason</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->reason){{ $leave->reason }}
                    @else<span class="italic text-slate-400">Not set</span>
                    @endif</dd></div>
                    @if($leave->decision_note)
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">{{ $leave->status === 'rejected' ? 'Rejection reason' : ($leave->status === 'cancelled' ? 'Cancellation reason' : 'Decision note') }}</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $leave->decision_note }}</dd></div>
                    @endif
                    {{-- Two-step approval (2026-12-04): a head-approved leave is
                         NOT finally approved yet — the balance days are only
                         reserved until HR final-approves it. --}}
                    @if($leave->status === 'head_approved')
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Final approval</dt><dd class="mt-0.5 text-sm text-slate-900">Approved by the Department Head — awaiting HR final approval. Balance days are reserved, not yet used.</dd></div>
                    @endif
                </dl>
            </div>
        </div>
    </div>
</x-app-layout>
