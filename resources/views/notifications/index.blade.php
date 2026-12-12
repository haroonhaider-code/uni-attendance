<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Notifications
        </h1>
        <p class="mt-1 text-sm text-slate-600">Leave decisions and device alerts, in one place.</p>
        <p class="mt-2 text-sm"><a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 font-medium text-sky-700 underline rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">&larr; Back to Dashboard</a></p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">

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
                <div class="border-b border-slate-100 px-6 py-4 flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">Your notifications</h3>
                        <p class="mt-0.5 text-sm text-slate-600">No email is sent while SMTP is off.</p>
                    </div>
                    @if(auth()->user()->unreadNotifications->isNotEmpty())
                    <form method="POST" action="{{ route('notifications.read-all') }}" class="shrink-0">
                        @csrf
                        <button type="submit" class="text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Mark all as read</button>
                    </form>
                    @endif
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse($notifications as $n)
                        <div class="px-6 py-4 {{ $n->read_at ? '' : 'bg-sky-50/50' }}">
                            {{-- Unread wali notification par "Unread" badge + halki neeli background; "View leave/device" seedha us record par le jata hai, list par nahi. --}}
                            <p class="text-sm text-slate-900">{{ $n->data['message'] ?? 'Notification' }} @if(! $n->read_at)<span class="ml-1 inline-flex items-center rounded-full bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-800">Unread</span>@endif</p>
                            <p class="mt-1 text-xs text-slate-600">{{ $n->created_at->format('d M Y, h:i A') }}@if($n->data['decision_note'] ?? null)
                             · Note: {{ $n->data['decision_note'] }}@endif</p>
                            <div class="mt-2 flex items-center gap-3">
                                @if(($n->data['leave_id'] ?? null))
                                    <a href="{{ route('leaves.show', $n->data['leave_id']) }}" class="text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View leave</a>
                                @endif
                                @if(($n->data['device_id'] ?? null))
                                    <a href="{{ route('devices.show', $n->data['device_id']) }}" class="text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">View device</a>
                                @endif
                                @if(! $n->read_at)
                                    <form method="POST" action="{{ route('notifications.read', $n->id) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="text-sm font-semibold text-slate-600 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Mark as read</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="px-6 py-12 text-center">
                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" /></svg></span>
                            <p class="mt-3 text-sm font-semibold text-slate-900">No notifications yet</p>
                            <p class="mt-1 text-sm text-slate-600">Leave decisions and device alerts will appear here.</p>
                            <p class="mt-3 text-sm"><a href="{{ route('leaves.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 font-medium text-sky-700 underline rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">Check your leave status on the Leaves page &rarr;</a></p>
                        </div>
                    @endforelse
                </div>
                @if($notifications->hasPages())
                    <div class="px-6 py-4">{{ $notifications->links() }}</div>
                @endif
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
