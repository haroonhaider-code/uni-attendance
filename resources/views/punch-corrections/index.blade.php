<x-app-layout>
    {{-- Decide panel polish (Haroon, 2026-12-08): faisla panel mein hi hota hai, asal buttons se, aur har maloomat pehli nazar mein dikhti hai. Sirf layout badla hai, route aur validation wahi hain. --}}
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 font-semibold text-2xl text-slate-900 leading-tight">
            Punch Correction Requests
        </h2>
        <p class="mt-1 text-sm text-slate-600">Missed-punch correction requests - claimed times, reason and decision.</p>
        <p class="mt-2 text-sm"><a href="{{ route('dashboard') }}" class="font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">&larr; Back to Dashboard</a></p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($noLinkedEmployee ?? false)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Your account is not linked to any employee record yet - please ask an admin to link your account first.
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                    <form method="GET" action="{{ route('punch-corrections.index') }}" class="flex flex-wrap gap-2">
                        <label for="status" class="sr-only">Filter by status</label>
                        <select id="status" name="status" aria-label="Filter correction requests by status" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="">All statuses</option>
                            @foreach (['pending' => 'Pending', 'forwarded' => 'Forwarded to HR', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label)
                                <option value="{{ $value }}" {{ $status == $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Filter</button>
                        @if ($status)
                            <a href="{{ route('punch-corrections.index') }}" class="text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Clear</a>
                        @endif
                    </form>
                    @if($noLinkedEmployee ?? false)
                        <span class="bg-slate-200 text-slate-600 px-4 py-2 rounded-lg text-sm font-semibold text-center shadow-sm cursor-not-allowed" aria-disabled="true" title="Please ask an admin to link your account first">+ Request Correction</span>
                    @else
                        <a href="{{ route('punch-corrections.create') }}" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold text-center shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Request Correction</a>
                    @endif
                </div>

                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Employee</th>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Date &amp; Claimed</th>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Reason</th>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Decision</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    @forelse($requests as $r)
                        {{-- Decide panel (Haroon, 2026-12-07): har request ki
                             apni tbody hai jis par Alpine ka open state hai,
                             is liye Decide button sirf usi row ka panel
                             kholta hai. $canDecideCorrection sirf un rows par
                             true hota hai jin ka faisla dekhne wala kar sakta
                             hai (pending, apni request nahi, aur head ke
                             liye forwarded row nahi), baaki rows par panel
                             banta hi nahi. --}}
                        @php
                            $isOwn = (int) ($actorEmployeeId ?? (auth()->user()->employee_id ?? 0)) === (int) $r->employee_id;
                            $isDecider = auth()->user()->can('manage-punch-corrections');
                            $canDecideCorrection = $isDecider && $r->status === 'pending' && ! $isOwn && ! (($isDeptManager ?? false) && $r->head_decided_at);
                        @endphp
                        <tbody x-data="{ open: {{ ($decideId ?? 0) === (int) $r->id ? 'true' : 'false' }} }" class="divide-y divide-slate-100 bg-white">
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-slate-900">@if($r->employee?->name){{ $r->employee->name }}
                                    @else<span class="italic text-slate-400">Not set</span>
                                    @endif</p>
                                    <p class="text-xs text-slate-600">ID @if($r->employee?->employee_id){{ $r->employee->employee_id }}
                                    @else<span class="italic text-slate-400">Not set</span>
                                    @endif</p>
                                </td>
                                {{-- Date & Claimed (2026-12-07, Haroon): date aur dono
                                     claimed times ek hi column mein, teen alag columns
                                     table ko chaura karke card se bahar dhakel dete the.
                                     Sirf ek time claim ho to wahi ek dikhta hai. --}}
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-slate-900">{{ \Carbon\Carbon::parse($r->date)->format('d M Y') }}</p>
                                    <p class="text-xs text-slate-600">@if($r->claimed_in && $r->claimed_out){{ \Carbon\Carbon::parse($r->claimed_in)->format('h:i A') }} - {{ \Carbon\Carbon::parse($r->claimed_out)->format('h:i A') }}@elseif($r->claimed_in){{ \Carbon\Carbon::parse($r->claimed_in)->format('h:i A') }}@elseif($r->claimed_out){{ \Carbon\Carbon::parse($r->claimed_out)->format('h:i A') }}@else<span class="italic text-slate-400">Not set</span>@endif</p>
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ $r->reason }}</td>
                                {{-- Decision (2026-12-07, Haroon): naya layout, Status
                                     aur Decision ab ek hi column hain. Upar badge (state),
                                     neeche ek short line (kisne, kab). Har state ki sirf
                                     apni line dikhti hai; decided rows par head step nahi
                                     dikhta, woh audit log mein hai. --}}
                                <td class="px-4 py-3">
                                    @if($r->status === 'approved')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Approved</span>
                                        @if($r->decidedBy)
                                            <p class="mt-1 text-sm font-semibold text-slate-900">By {{ $r->decidedBy->name }}</p>
                                        @endif
                                        @if($r->decided_at)
                                            <p class="text-xs text-slate-600">{{ $r->decided_at->format('d M Y, h:i A') }}</p>
                                        @endif
                                        @if($r->decision_note)
                                            <p class="mt-1 text-xs text-slate-600">{{ $r->decision_note }}</p>
                                        @endif
                                    @elseif($r->status === 'rejected')
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30"><span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>Rejected</span>
                                        @if($r->decidedBy)
                                            <p class="mt-1 text-sm font-semibold text-slate-900">By {{ $r->decidedBy->name }}</p>
                                        @endif
                                        @if($r->decided_at)
                                            <p class="text-xs text-slate-600">{{ $r->decided_at->format('d M Y, h:i A') }}</p>
                                        @endif
                                        @if($r->decision_note)
                                            <p class="mt-1 text-xs text-slate-600">{{ $r->decision_note }}</p>
                                        @endif
                                    @elseif($r->isForwardedToHr())
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-600/30"><span class="h-1.5 w-1.5 rounded-full bg-sky-500"></span>Forwarded to HR</span>
                                        @if($r->headDecidedBy)
                                            <p class="mt-1 text-sm font-semibold text-slate-900">By {{ $r->headDecidedBy->name }}</p>
                                        @endif
                                        @if($r->head_decided_at)
                                            <p class="text-xs text-slate-600">{{ $r->head_decided_at->format('d M Y, h:i A') }}</p>
                                        @endif
                                        @if($r->head_decision_note)
                                            <p class="mt-1 text-xs text-slate-600">{{ $r->head_decision_note }}</p>
                                        @endif
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Pending</span>
                                        <p class="mt-1 text-sm font-semibold text-slate-900">Awaiting head approval</p>
                                    @endif
                                </td>
                                <td class="text-right px-4 py-3">
                                    @if($canDecideCorrection)
                                        {{-- Decide button: sirf usi row ka panel
                                             kholta hai, faisla panel mein hota
                                             hai, is cell mein nahi. --}}
                                        <button type="button" @click="open = ! open" :aria-expanded="open.toString()" class="inline-flex items-center gap-1 rounded-lg bg-sky-700 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Decide <svg class="h-3.5 w-3.5 transition-transform" :class="{ 'rotate-180': open }" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg></button>
                                    @elseif($r->status === 'pending' && $isOwn && $isDecider)
                                        {{-- Round 3 (Team 3 P1): the Approve/Reject buttons
                                             were shown on your OWN request too - the server
                                             403s a self-decision, so they only ever failed.
                                             Your own request shows a note instead; another
                                             approver decides it. --}}
                                        <span class="text-xs text-slate-600">Your own request - another approver decides it.</span>
                                    @endif
                                    {{-- D21: Withdraw - sirf owner ko dikhta hai, approver gate se bahar (plain employee ke paas woh gate nahi hota). --}}
                                    @if($r->status === 'pending' && $isOwn)
                                    <form method="POST" action="{{ route('punch-corrections.destroy', $r) }}" class="inline" onsubmit="return confirm('Withdraw this correction request? You can file a new one later if needed.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-slate-600 hover:text-slate-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Withdraw</button>
                                    </form>
                                    @endif
                                </td>
                            </tr>
                            @if($canDecideCorrection)
                            {{-- Decide panel (Haroon, 2026-12-07): faisla is
                                 poori chaudai wali row mein hota hai, table
                                 ke aakhri cell mein ghusa hua nahi. Approve
                                 aur Reject alag alag forms hain, route aur
                                 validation wahi hain. Bina JavaScript ke
                                 panel khula rehta hai (directory accordion
                                 wala fallback), is liye kuch chhupta nahi. --}}
                            <tr :class="{ 'hidden': ! open }">
                                <td colspan="5" class="bg-slate-50 px-6 py-4">
                                    <p class="text-sm font-semibold text-slate-900">Decide: @if($r->employee?->name){{ $r->employee->name }}@else<span class="italic text-slate-400">Not set</span>@endif, {{ \Carbon\Carbon::parse($r->date)->format('d M Y') }}</p>
                                    <div class="mt-3 flex flex-col gap-4 sm:flex-row sm:gap-8">
                                        <form method="POST" action="{{ route('punch-corrections.approve', $r) }}" class="flex flex-col gap-1">
                                            @csrf
                                            <label for="approve-note-{{ $r->id }}" class="text-xs font-semibold text-slate-700">Approval note</label>
                                            <span class="flex items-center gap-2">
                                                <input id="approve-note-{{ $r->id }}" type="text" name="decision_note" placeholder="Note (optional)" maxlength="1000" aria-label="Approval note for {{ $r->employee?->name }}" class="w-56 rounded-md border-slate-300 text-xs shadow-sm focus:border-sky-500 focus:ring-sky-500 py-1.5 px-2">
                                                <button type="submit" class="inline-flex items-center rounded-lg bg-emerald-600 px-3.5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">{{ ($isDeptManager ?? false) ? 'Approve & Forward to HR' : 'Approve' }}</button>
                                            </span>
                                        </form>
                                        <form method="POST" action="{{ route('punch-corrections.reject', $r) }}" class="flex flex-col gap-1">
                                            @csrf
                                            <label for="reject-note-{{ $r->id }}" class="text-xs font-semibold text-slate-700">Rejection reason</label>
                                            <span class="flex items-center gap-2">
                                                <input id="reject-note-{{ $r->id }}" type="text" name="decision_note" placeholder="Reason (required)" required aria-label="Rejection reason for {{ $r->employee?->name }}" class="w-56 rounded-md border-slate-300 text-xs shadow-sm focus:border-sky-500 focus:ring-sky-500 py-1.5 px-2">
                                                <button type="submit" class="inline-flex items-center rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-red-700 shadow-sm ring-1 ring-inset ring-red-300 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Reject</button>
                                            </span>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            @endif
                        </tbody>
                        @empty
                        <tbody class="divide-y divide-slate-100 bg-white">
                            <tr>
                                <td colspan="5" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No correction requests yet</p>
                                    <p class="mt-1 text-sm text-slate-600">If a fingerprint punch was missed, request a correction here.</p>
                                    @if(! ($noLinkedEmployee ?? false))
                                    <a href="{{ route('punch-corrections.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Request Correction</a>
                                    @endif
                                </td>
                            </tr>
                        </tbody>
                        @endforelse
                </table>
                </div>

                <div class="mt-4">
                    {{ $requests->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
