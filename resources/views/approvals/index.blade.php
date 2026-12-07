<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            {{ __('Pending Approvals') }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">Sensitive actions need a second admin before they apply. Nothing below has taken effect yet. The requester alone cannot approve their own request.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700" role="status">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ session('error') }}</div>
            @endif

            @if (\App\Models\User::query()->whereIn('role', ['admin', 'super_admin'])->where('is_active', true)->count() < 2)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="note">There is only one active admin / super_admin account right now, so no request can ever get a second approval. Maker-checker needs at least two admin / super_admin accounts. Add a second admin login (Users &rarr; Create User) before relying on this queue.</div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">Waiting for approval</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Approve runs the action (delete, restore, overtime approval). Reject drops the request and nothing happens.</p>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse($pending as $request)
                        <div class="px-6 py-4">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p class="font-semibold text-slate-900 text-sm">{{ $request->actionLabel() }}</p>
                                    <p class="text-sm text-slate-600">{{ $request->description ?? 'No description' }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500">Requested by {{ $request->requester?->email ?? 'Not available' }} · {{ $request->created_at?->format('d M Y, h:i A') }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <form method="POST" action="{{ route('approvals.approve', $request) }}" class="inline" onsubmit="return confirm('Approve this request? This runs the action: {{ $request->actionLabel() }}. And it cannot be undone.');">
                                        @csrf
                                        <button type="submit" class="inline-flex items-center rounded-lg bg-emerald-600 px-3 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">Approve</button>
                                    </form>
                                    <form method="POST" action="{{ route('approvals.reject', $request) }}" class="inline">
                                        @csrf
                                        <label for="decision_note_{{ $request->id }}" class="sr-only">Reason for rejecting</label>
                                        <input id="decision_note_{{ $request->id }}" type="text" name="decision_note" placeholder="Reason (optional)" maxlength="500" class="inline-block w-40 rounded-lg border-slate-300 text-sm focus:border-sky-500 focus:ring-sky-500">
                                        <button type="submit" class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-red-700 shadow-sm ring-1 ring-inset ring-red-200 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500">Reject</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="px-6 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-900">Nothing waiting</p>
                            <p class="mt-1 text-sm text-slate-600">No sensitive action is waiting for a second approval.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">Recently decided</h3>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse($decided as $request)
                        <div class="px-6 py-4">
                            <p class="font-semibold text-slate-900 text-sm">{{ $request->actionLabel() }}
                                <span class="ml-1 inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold {{ $request->status === 'approved' ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-700' }}">{{ ucfirst($request->status) }}</span>
                            </p>
                            <p class="text-sm text-slate-600">{{ $request->description ?? 'No description' }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">Requested by {{ $request->requester?->email ?? 'Not available' }} · decided by {{ $request->approver?->email ?? 'Not available' }} on {{ $request->decided_at?->format('d M Y, h:i A') }}@if($request->decision_note) · {{ $request->decision_note }}@endif</p>
                        </div>
                    @empty
                        <div class="px-6 py-8 text-center">
                            <p class="text-sm text-slate-600">No requests decided yet.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
