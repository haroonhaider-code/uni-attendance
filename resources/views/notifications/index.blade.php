<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-2xl text-slate-900 leading-tight">
            Notifications
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl">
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
                        <h3 class="text-base font-semibold text-slate-900">Your notifications</h3>
                        <p class="mt-0.5 text-sm text-slate-600">Leave decisions (approved, rejected, cancelled) and device alerts (offline / back online) appear here. No email is sent while SMTP is off.</p>
                    </div>
                    <form method="POST" action="{{ route('notifications.read-all') }}" class="shrink-0">
                        @csrf
                        <button type="submit" class="text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Mark all as read</button>
                    </form>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse($notifications as $n)
                        <div class="px-6 py-4 {{ $n->read_at ? '' : 'bg-sky-50/50' }}">
                            <p class="text-sm text-slate-900">{{ $n->data['message'] ?? 'Notification' }}</p>
                            <p class="mt-1 text-xs text-slate-600">{{ $n->created_at->format('d M Y, h:i A') }}@if($n->data['decision_note'] ?? null) · Note: {{ $n->data['decision_note'] }}@endif</p>
                            <div class="mt-2 flex items-center gap-3">
                                @if(($n->data['leave_id'] ?? null))
                                    <a href="{{ route('leaves.index') }}" class="text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View leaves</a>
                                @endif
                                @if(($n->data['device_id'] ?? null))
                                    <a href="{{ route('devices.index') }}" class="text-sm font-semibold text-sky-700 hover:text-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">View devices</a>
                                @endif
                                @if(! $n->read_at)
                                    <form method="POST" action="{{ route('notifications.read', $n->id) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="text-sm font-semibold text-slate-600 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Mark as read</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="px-6 py-8 text-center text-sm text-slate-600">No notifications yet — leave decisions will appear here.</p>
                    @endforelse
                </div>
                @if($notifications->hasPages())
                    <div class="px-6 py-4">{{ $notifications->links() }}</div>
                @endif
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
