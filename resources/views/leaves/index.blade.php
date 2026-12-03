<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-900 leading-tight">
            Leaves
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Flash messages come from the global slot in layouts/app —
                 no per-page success slot here (Panel Round 3: no duplicates). --}}

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($noLinkedEmployee)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    Aapka account abhi kisi employee record se linked nahi hai — aapki leaves yahan nahi dikhengi aur balance 0 dikhega. Admin se apna account link karwayein.
                </div>
            @endif

            @can('manage-employees')
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-6 py-5">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">Leave Balances — {{ $year }}</h3>
                        <p class="mt-0.5 text-sm text-slate-500">Remaining = entitled minus used (approved leaves).</p>
                    </div>
                    <a href="{{ route('leave-balances.index') }}" class="shrink-0 text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Adjust entitlements &rarr;</a>
                </div>
                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Employee</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Casual Left</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Earned Left</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Sick Left</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($allBalances as $empId => $rows)
                            @php $emp = $rows->first()?->employee; @endphp
                            <tr class="transition hover:bg-sky-50/50">
                                <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $emp?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ ($rows->firstWhere('type', 'casual')?->remaining() ?? 0) }} / {{ $rows->firstWhere('type', 'casual')?->entitled ?? 0 }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ ($rows->firstWhere('type', 'earned')?->remaining() ?? 0) }} / {{ $rows->firstWhere('type', 'earned')?->entitled ?? 0 }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ ($rows->firstWhere('type', 'sick')?->remaining() ?? 0) }} / {{ $rows->firstWhere('type', 'sick')?->entitled ?? 0 }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-8 text-center text-sm text-slate-600">No balances yet — run <code>php artisan db:seed</code> to create default balances.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </section>
            @else
            <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-base font-semibold text-slate-900">My Leave Balance — {{ $year }}</h3>
                    <p class="mt-0.5 text-sm text-slate-500">Remaining = entitled minus used (approved leaves).</p>
                </div>
                <div class="grid grid-cols-1 gap-4 px-6 py-5 sm:grid-cols-3">
                    @foreach(['casual' => 'Casual', 'earned' => 'Earned', 'sick' => 'Sick'] as $type => $label)
                        @php $b = $myBalances[$type] ?? null; @endphp
                        <div class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-4">
                            <p class="text-sm font-semibold text-slate-700">{{ $label }}</p>
                            <p class="mt-1 text-3xl font-bold tracking-tight text-slate-900">{{ $b ? $b->remaining() : 0 }} <span class="text-sm font-semibold text-slate-500">days left</span></p>
                            <p class="mt-1 text-xs text-slate-500">Entitled {{ $b ? $b->entitled : 0 }} · Used {{ $b ? $b->used : 0 }}</p>
                        </div>
                    @endforeach
                </div>
            </section>
            @endcan

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                    <form method="GET" action="{{ route('leaves.index') }}" class="flex flex-wrap gap-2">
                        <label for="status" class="sr-only">Filter by status</label>
                        <select id="status" name="status" aria-label="Filter leaves by status" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                            <option value="">All statuses</option>
                            @foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'] as $value => $label)
                                <option value="{{ $value }}" {{ $status == $value ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="bg-white text-slate-700 ring-1 ring-inset ring-slate-300 px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Filter</button>
                        @if ($status)
                            <a href="{{ route('leaves.index') }}" class="text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Clear</a>
                        @endif
                    </form>
                    <a href="{{ route('leaves.create') }}" class="bg-sky-600 text-white px-4 py-2 rounded-lg text-sm font-semibold text-center shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Apply Leave</a>
                </div>

                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Employee</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Type</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">From</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">To</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Reason</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Status</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Decided By</th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($leaves as $l)
                            <tr class="transition hover:bg-sky-50/50">
                                <td class="whitespace-nowrap px-6 py-4">
                                    <p class="font-semibold text-slate-900">{{ $l->employee?->name ?? '—' }}</p>
                                    <p class="text-xs text-slate-600">ID {{ $l->employee?->employee_id ?? '—' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ ucfirst($l->type) }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }}</td>
                                <td class="px-6 py-4 text-slate-600">{{ $l->reason ?? '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4">@if($l->status === 'pending')<span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/30"><span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>Pending</span>@elseif($l->status === 'approved')<span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>Approved</span>@elseif($l->status === 'rejected')<span class="inline-flex items-center gap-1.5 rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-inset ring-red-600/30"><span class="h-1.5 w-1.5 rounded-full bg-red-500"></span>Rejected</span>@elseif($l->status === 'cancelled')<span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300"><span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span>Cancelled</span>@else<span class="text-slate-600">{{ $l->status }}</span>@endif</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">
                                    @if($l->decidedBy)
                                        {{ $l->decidedBy->name }}@if($l->decided_at)<br><span class="text-xs text-slate-600">{{ \Carbon\Carbon::parse($l->decided_at)->format('d M Y, h:i A') }}</span>@endif
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap px-6 py-4">
                                    @can('approve-leaves')
                                    @if($l->status === 'pending')
                                        <form method="POST" action="{{ route('leaves.approve', $l) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="text-emerald-700 hover:text-emerald-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Approve</button>
                                        </form>
                                        <form method="POST" action="{{ route('leaves.reject', $l) }}" class="inline">
                                            @csrf
                                            <input type="text" name="decision_note" placeholder="Reason (required)" required aria-label="Rejection reason for {{ $l->employee?->name }}" class="w-36 border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm text-xs py-1 px-2">
                                            <button type="submit" class="text-red-600 hover:text-red-700 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Reject</button>
                                        </form>
                                    @endif
                                    @endcan
                                    {{-- Edit: admin any status; the owner only while the leave is
                                         still pending (a decided leave is frozen for its owner). --}}
                                    @if($isAdmin || (auth()->user()->employee_id === $l->employee_id && $l->status === 'pending'))
                                    <a href="{{ route('leaves.edit', $l) }}" class="text-sky-700 hover:text-sky-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Edit</a>
                                    @endif
                                    {{-- Cancel (Panel Round 3): pending leave — its owner or an
                                         admin; approved leave — admin only, with a mandatory
                                         reason (HR approval path). --}}
                                    @if($l->status === 'pending' && ($isAdmin || auth()->user()->employee_id === $l->employee_id))
                                        <form method="POST" action="{{ route('leaves.cancel', $l) }}" class="inline" onsubmit="return confirm('Cancel {{ ucfirst($l->type) }} leave of {{ $l->employee?->name }} ({{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} – {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }})?');">
                                            @csrf
                                            <button type="submit" class="text-slate-600 hover:text-slate-900 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Cancel</button>
                                        </form>
                                    @elseif($l->status === 'approved' && $isAdmin)
                                        <form method="POST" action="{{ route('leaves.cancel', $l) }}" class="inline">
                                            @csrf
                                            <input type="text" name="decision_note" placeholder="Cancel reason (required)" required aria-label="Cancel reason for {{ $l->employee?->name }}" class="w-36 border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm text-xs py-1 px-2">
                                            <button type="submit" class="text-slate-600 hover:text-slate-900 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Cancel</button>
                                        </form>
                                    @endif
                                    {{-- Delete: admin only, and never an approved leave (approved
                                         leaves are cancelled, not deleted). --}}
                                    @if($isAdmin && $l->status !== 'approved')
                                    <form method="POST" action="{{ route('leaves.destroy', $l) }}" class="inline" onsubmit="return confirm('Delete {{ ucfirst($l->type) }} leave of {{ $l->employee?->name }} ({{ \Carbon\Carbon::parse($l->from_date)->format('d M Y') }} – {{ \Carbon\Carbon::parse($l->to_date)->format('d M Y') }})? This cannot be undone.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Delete</button>
                                    </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-6 py-12 text-center">
                                    @if($status)
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No leaves found for this search</p>
                                        <p class="mt-1 text-sm text-slate-600">Try a different search or clear the filter.</p>
                                    @else
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No leaves yet</p>
                                        <p class="mt-1 text-sm text-slate-600">Leave requests will appear here once submitted.</p>
                                        <a href="{{ route('leaves.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Apply Leave</a>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>

                <div class="mt-4">
                    {{ $leaves->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
