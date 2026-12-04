<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-2xl text-slate-900 leading-tight">
            Backups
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

            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">Database Backups</h3>
                        <p class="mt-0.5 text-sm text-slate-600">Nightly backup runs at 02:00, last 7 kept. Downloads and restores are audit-logged. Restore overwrites the live database (a safety copy is taken first). There is no delete button here on purpose — retention is owned by the backup command.</p>
                    </div>
                    <form method="POST" action="{{ route('backups.run') }}" class="shrink-0">
                        @csrf
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Run backup now</button>
                    </form>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse($backups as $b)
                        <div class="px-6 py-4 flex items-center justify-between gap-4">
                            <div>
                                <p class="font-semibold text-slate-900 text-sm">{{ $b['name'] }}</p>
                                <p class="text-sm text-slate-600">{{ number_format($b['size'] / 1024, 1) }} KB · {{ $b['modified']->format('d M Y, h:i A') }}</p>
                            </div>
                            <div class="flex items-center gap-3">
                                <form method="POST" action="{{ route('backups.restore', $b['name']) }}" class="inline" onsubmit="return confirm('Restore {{ $b['name'] }} over the LIVE database? The current database is saved as a pre-restore safety copy first, but this still overwrites live data. Stop the app first, then confirm.');">
                                    @csrf
                                    <button type="submit" class="text-sm font-semibold text-amber-700 hover:text-amber-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Restore</button>
                                </form>
                                <a href="{{ route('backups.download', $b['name']) }}" class="text-sm font-semibold text-sky-700 hover:text-sky-700">Download</a>
                            </div>
                        </div>
                    @empty
                        <p class="px-6 py-8 text-center text-sm text-slate-600">No backups yet.</p>
                    @endforelse
                </div>
            </div>
            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline">Back to Dashboard</a>
            </div>
        </div>
    </div>
</x-app-layout>
