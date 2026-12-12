<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            {{ __('Pending Approvals') }}
        </h1>
        <p class="mt-1 text-sm text-slate-600">Nothing below has taken effect yet. A second admin must approve it.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- UX review must-fix 2 (2026-12-12): success/error ka
                 message ab sirf layout mein ek dafa dikhta hai.
                 Yahan apna block dobara NAHI lagana, warna wohi
                 message do dafa aayega. --}}
            {{-- Live test fix (2026-12-12): approve/reject fail ho to
                 controller withErrors bhejta hai, session error
                 NAHI. Woh ghalti yahan dikhani hai, warna user ko
                 khamoshi milti hai aur wajah pata NAHI chalti.
                 Success wala block yahan NAHI hai, woh layout mein
                 ek dafa hai. --}}
            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif


            @if (\App\Models\User::query()->whereIn('role', ['admin', 'super_admin'])->where('is_active', true)->count() < 2)
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="note">Only one admin account exists. Add a second admin (Users &rarr; Create User).</div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">Waiting for approval</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Approve runs the action. Reject drops the request.</p>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse($pending as $request)
                        <div class="px-6 py-4">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <p class="font-semibold text-slate-900 text-sm">{{ $request->actionLabel() }}</p>
                                    <p class="text-sm text-slate-600">{{ $request->description ?? '-' }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500">Requested by {{ $request->requester?->email ?? '-' }} · {{ $request->created_at?->format('d M Y, h:i A') }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <form method="POST" action="{{ route('approvals.approve', $request) }}" class="inline" data-confirm="Approve this request? This runs the action - {{ $request->actionLabel() }} - and it cannot be undone.">
                                        @csrf
                                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Approve</button>
                                    </form>
                                    <form method="POST" action="{{ route('approvals.reject', $request) }}" class="inline">
                                        @csrf
                                        <label for="decision_note_{{ $request->id }}" class="sr-only">Reason for rejecting</label>
                                        <input id="decision_note_{{ $request->id }}" type="text" name="decision_note" placeholder="Reason (optional)" maxlength="500" class="inline-block w-40 rounded-lg border-slate-400 text-sm focus:border-sky-600 focus:ring-sky-600 min-h-11" @error('decision_note') aria-invalid="true" aria-describedby="decision_note_{{ $request->id }}-error" @enderror>
                                        <x-input-error id="decision_note_{{ $request->id }}-error" :messages="$errors->get('decision_note')" class="mt-1 w-full" />
                                        <x-danger-button>Reject</x-danger-button>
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
                            <p class="text-sm text-slate-600">{{ $request->description ?? '-' }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">Requested by {{ $request->requester?->email ?? '-' }} · decided by {{ $request->approver?->email ?? '-' }} on {{ $request->decided_at?->format('d M Y, h:i A') }}</p>
                            @if($request->decision_note)<p class="mt-0.5 text-xs text-slate-500">Note: {{ $request->decision_note }}</p>@endif
                        </div>
                    @empty
                        <div class="px-6 py-8 text-center">
                            <p class="text-sm text-slate-600">No requests decided yet.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
