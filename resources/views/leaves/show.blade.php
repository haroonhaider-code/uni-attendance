{{--
    leaves/show.blade.php - read-only leave detail (Round 6 P2).
    GET /leaves/{id} used to redirect to edit(), which 403s the owner
    of a decided leave - so a decided leave had no view at all. This
    page shows everything, edits nothing; editing stays on leaves.edit.
--}}
<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
                <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">{{ ucfirst($leave->type) }} Leave - @if($leave->employee?->name){{ $leave->employee->name }}
                @else<span class="italic text-slate-500">Not set</span>
                @endif</h1>
                <p class="mt-1 text-sm text-slate-600">Read-only detail.@if($leave->status === 'pending') To change it, use Edit.@elseif($leave->status === 'head_approved') Head approved, awaiting HR.@else Decided. It can no longer be edited.@endif</p>
            </div>
            <div class="flex gap-2">
                {{-- Master Report 10: same Edit gate as leaves/index - an approver (not a DM) may edit a non-final leave that is not their own decided one; the owner may edit only their own PENDING leave. The server guard (LeaveController::edit) still decides; this only stops offering a link that 403s. --}}
                @php $showIsOwner = $isOwner ?? false; $showCanApprove = auth()->user()?->can('approve-leaves') ?? false; @endphp
                @if((($showCanApprove && ! auth()->user()->isDepartmentManager()) && ! in_array($leave->status, ['rejected', 'cancelled'], true) && ! ($showIsOwner && $leave->status !== 'pending')) || ($showIsOwner && $leave->status === 'pending'))
                <a href="{{ route('leaves.edit', $leave) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Edit</a>
                @endif
                <a href="{{ route('leaves.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">&larr; Back to Leaves</a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8 space-y-6">
            {{-- Live test fix (2026-12-12): yahan se Approve/Reject
                 fail ho to controller withErrors bhejta hai.
                 Decision note ki ghalti field ke neeche dikhti hai,
                 lekin asal wajah (maslan leave pehle se decided)
                 yahan summary mein dikhani hai, warna user ko
                 khamoshi milti hai. Success yahan NAHI likhna,
                 woh layout mein ek dafa dikhta hai. --}}
            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4 flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-lg font-semibold text-slate-900">Leave details</h3>
                    @if($leave->status === 'pending')
                        <span class="inline-flex items-center rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30">Pending</span>
                    @elseif($leave->status === 'head_approved')
                        <span class="inline-flex items-center rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/20">Head approved - awaiting HR</span>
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
                    @else<span class="italic text-slate-500">Not set</span>
                    @endif 
                    @if($leave->employee)<span class="font-normal text-slate-600">(ID {{ $leave->employee->employee_id }})</span>
                    @endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Type</dt><dd class="mt-0.5 text-sm text-slate-900">{{ ucfirst($leave->type) }}</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">From</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->from_date){{ \Carbon\Carbon::parse($leave->from_date)->format('d M Y') }}
                    @else<span class="italic text-slate-500">Not set</span>
                    @endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">To</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->to_date){{ \Carbon\Carbon::parse($leave->to_date)->format('d M Y') }}
                    @else<span class="italic text-slate-500">Not set</span>
                    @endif</dd></div>
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Half day</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->half_day) Yes - 
                    @if($leave->half_period === 'first_half')First half (morning)
                    @elseif($leave->half_period === 'second_half')Second half (afternoon)
                    @else<span class="italic text-slate-500">Not set</span>
                    @endif 
                    @else No 
                    @endif</dd></div>
                    {{-- Decided by: on an approved leave this is the HR final
                         approver (step 2). On a head-approved leave the
                         decider IS the Head (step 1) - finalApprove()
                         overwrites it only at the final step - and on a
                         rejected leave it may be either step, so only the
                         approved case gets the step-2 label. --}}
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">@if($leave->status === 'approved')Step 2 - Final approval (HR)@else Decided by @endif</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->decidedBy?->name){{ $leave->decidedBy->name }}
                    @else<span class="italic text-slate-500">Not set</span>
                    @endif 
                    @if($leave->decided_at) &middot; {{ \Carbon\Carbon::parse($leave->decided_at)->format('d M Y, h:i A') }} 
                    @endif</dd></div>
                    {{-- Master Report 8 P1: the head approver is kept in
                         head_decided_* - finalApprove() overwrites
                         decided_by, so this row is the only place the
                         first-step approver survives. Shown whenever a
                         head approval happened, at any later status. --}}
                    @if($leave->head_decided_by)
                    <div><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Step 1 - Head approval</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->headDecidedBy?->name){{ $leave->headDecidedBy->name }}
                    @else<span class="italic text-slate-500">Not set</span>
                    @endif 
                    @if($leave->head_decided_at) &middot; {{ \Carbon\Carbon::parse($leave->head_decided_at)->format('d M Y, h:i A') }} 
                    @endif</dd></div>
                    @endif
                    @if($leave->head_decision_note)
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Head approval note</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $leave->head_decision_note }}</dd></div>
                    @endif
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Reason</dt><dd class="mt-0.5 text-sm text-slate-900">@if($leave->reason){{ $leave->reason }}
                    @else<span class="italic text-slate-500">Not set</span>
                    @endif</dd></div>
                    @if($leave->decision_note)
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">{{ $leave->status === 'rejected' ? 'Rejection reason' : ($leave->status === 'cancelled' ? 'Cancellation reason' : 'Decision note') }}</dt><dd class="mt-0.5 text-sm text-slate-900">{{ $leave->decision_note }}</dd></div>
                    @endif
                    {{-- Two-step approval (2026-12-04): a head-approved leave is
                         NOT finally approved yet - the balance days are only
                         reserved until HR final-approves it. --}}
                    @if($leave->status === 'head_approved')
                    <div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Final approval</dt><dd class="mt-0.5 text-sm text-slate-900">Head approved, awaiting HR. Days are reserved, not yet used.</dd></div>
                    @endif
                </dl>
            </div>

            {{-- Decide card (Haroon, 2026-12-07): leave request page par
                 faisla yahin hota hai, list par jaane ki zaroorat nahi.
                 Approve / Reject asal buttons hain, wahi routes aur
                 validation jo leaves/index ke Decide panel mein hain.
                 Apni leave par kabhi nahi dikhta - server bhi self
                 decision rokta hai, yahan sirf button chhupaya gaya hai. --}}
            @php
                $showIsOwner = $isOwner ?? false;
                $showCanDecide = auth()->user()?->can('approve-leaves') && $leave->status === 'pending' && ! $showIsOwner;
                $showCanFinalDecide = auth()->user()?->can('final-approve-leaves') && $leave->status === 'head_approved' && ! $showIsOwner;
            @endphp
            @if($showCanDecide || $showCanFinalDecide)
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-4">
                    <h3 class="text-lg font-semibold text-slate-900">Decide this leave</h3>
                    <p class="mt-0.5 text-sm text-slate-600">{{ $leave->employee?->name ?? 'Not set' }}, {{ ucfirst($leave->type) }} leave</p>
                </div>
                <div class="flex flex-col gap-4 px-6 py-5 sm:flex-row sm:gap-8">
                    @if($showCanDecide)
                    <form method="POST" action="{{ route('leaves.approve', $leave) }}" class="flex flex-col gap-1">
                        @csrf
                        <label for="show-approve-note" class="text-xs font-semibold text-slate-700">Approval note</label>
                        <span class="flex flex-wrap items-center gap-2">
                            <input id="show-approve-note" type="text" name="decision_note" placeholder="Note (optional)" maxlength="1000" aria-label="Approval note" class="w-full rounded-lg sm:w-56 border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 py-2 px-3 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="show-approve-note-error" @enderror>
                            <x-input-error id="show-approve-note-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Approve</button>
                        </span>
                    </form>
                    @else
                    <form method="POST" action="{{ route('leaves.final-approve', $leave) }}" class="flex flex-col gap-1">
                        @csrf
                        <label for="show-final-approve-note" class="text-xs font-semibold text-slate-700">Approval note</label>
                        <span class="flex flex-wrap items-center gap-2">
                            <input id="show-final-approve-note" type="text" name="decision_note" placeholder="Note (optional)" maxlength="1000" aria-label="Final approval note" class="w-full rounded-lg sm:w-56 border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 py-2 px-3 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="show-final-approve-note-error" @enderror>
                            <x-input-error id="show-final-approve-note-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Final Approve</button>
                        </span>
                    </form>
                    @endif
                    <form method="POST" action="{{ route('leaves.reject', $leave) }}" class="flex flex-col gap-1">
                        @csrf
                        <label for="show-reject-note" class="text-xs font-semibold text-slate-700">Rejection reason</label>
                        <span class="flex flex-wrap items-center gap-2">
                            <input id="show-reject-note" type="text" name="decision_note" placeholder="Reason (required)" required aria-label="Rejection reason" class="w-full rounded-lg sm:w-56 border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 py-2 px-3 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="show-reject-note-error" @enderror>
                            <x-input-error id="show-reject-note-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                            <x-danger-button>Reject</x-danger-button>
                        </span>
                    </form>
                </div>
            </div>
            @elseif(in_array($leave->status, ['pending', 'head_approved'], true) && $showIsOwner)
            <p class="rounded-xl border border-slate-200 bg-white px-5 py-3 text-sm text-slate-700 shadow-sm">Your own request - another approver decides it.</p>
            @endif
        </div>
    </div>
</x-app-layout>
