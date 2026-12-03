<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-900 leading-tight">
            Punch Correction Requests
        </h2>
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
                    Your account is not linked to any employee record yet — please ask an admin to link your account first.
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                    <form method="GET" action="{{ route('punch-corrections.index') }}" class="flex flex-wrap gap-2">
                        <label for="status" class="sr-only">Filter by status</label>
                        <select id="status" name="status" aria-label="Filter correction requests by status" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="">All statuses</option>
                            @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label)
                                <option value="{{ $value }}" {{ $status == $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Filter</button>
                        @if ($status)
                            <a href="{{ route('punch-corrections.index') }}" class="text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Clear</a>
                        @endif
                    </form>
                    @if($noLinkedEmployee ?? false)
                        <span class="bg-sky-700/40 text-white px-4 py-2 rounded-lg text-sm font-semibold text-center shadow-sm cursor-not-allowed" title="Please ask an admin to link your account first">+ Request Correction</span>
                    @else
                        <a href="{{ route('punch-corrections.create') }}" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold text-center shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Request Correction</a>
                    @endif
                </div>

                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Employee</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Date</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Claimed In</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Claimed Out</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Reason</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Status</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Decision</th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($requests as $r)
                            <tr class="hover:bg-slate-50">
                                <td class="whitespace-nowrap px-6 py-4">
                                    <p class="font-semibold text-slate-900">{{ $r->employee?->name ?? '—' }}</p>
                                    <p class="text-xs text-slate-600">ID {{ $r->employee?->employee_id ?? '—' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ \Carbon\Carbon::parse($r->date)->format('d M Y') }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $r->claimed_in ? \Carbon\Carbon::parse($r->claimed_in)->format('h:i A') : '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $r->claimed_out ? \Carbon\Carbon::parse($r->claimed_out)->format('h:i A') : '—' }}</td>
                                <td class="px-6 py-4 text-slate-600">{{ $r->reason }}</td>
                                <td class="whitespace-nowrap px-6 py-4">@if($r->status === 'pending')<span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Pending</span>@elseif($r->status === 'approved')<span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Approved</span>@elseif($r->status === 'rejected')<span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30"><span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>Rejected</span>@else<span class="text-slate-600">{{ $r->status }}</span>@endif</td>
                                <td class="px-6 py-4 text-slate-600">
                                    @if($r->decidedBy)
                                        {{ $r->decidedBy->name }}@if($r->decided_at)<br><span class="text-xs text-slate-600">{{ \Carbon\Carbon::parse($r->decided_at)->format('d M Y, h:i A') }}</span>@endif
                                    @else
                                        —
                                    @endif
                                    @if($r->decision_note)
                                        <p class="mt-1 text-xs text-slate-600">{{ $r->decision_note }}</p>
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap px-6 py-4">
                                    @can('manage-punch-corrections')
                                    @if($r->status === 'pending')
                                        {{-- Round 3 (Team 3 P1): the Approve/Reject buttons
                                             were shown on your OWN request too — the server
                                             403s a self-decision, so they only ever failed.
                                             Your own request shows a note instead; another
                                             approver decides it. --}}
                                        @if(auth()->user()->employee_id === $r->employee_id)
                                            <span class="text-xs text-slate-600">Your own request — another approver decides it.</span>
                                        @else
                                        <form method="POST" action="{{ route('punch-corrections.approve', $r) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="text-emerald-700 hover:text-emerald-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Approve</button>
                                        </form>
                                        <form method="POST" action="{{ route('punch-corrections.reject', $r) }}" class="inline">
                                            @csrf
                                            {{-- Round 6: the old narrow input was too small to type a reason in —
                                                 widened to match the decision-note inputs elsewhere. --}}
                                            <input type="text" name="decision_note" placeholder="Reason (required)" required aria-label="Rejection reason" class="w-56 border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm text-xs py-1 px-2">
                                            <button type="submit" class="text-red-600 hover:text-red-700 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Reject</button>
                                        </form>
                                        @endif
                                    @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-6 py-12 text-center">
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No correction requests yet</p>
                                    <p class="mt-1 text-sm text-slate-600">If a fingerprint punch was missed, request a correction here.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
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
