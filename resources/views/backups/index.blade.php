<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Backups
        </h1>
        <p class="mt-1 text-sm text-slate-600">Nightly database backups - download, restore, and retention.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- R12 (red-team 2026-12-09): page ab backup ki asal halat dikhata hai - "queued" ka waada nahi, sach. --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="px-6 py-4 space-y-1 text-sm">
                    @if (! $backupKeySet)
                        <p class="font-semibold text-red-700">Backups are OFF: encryption key (BACKUP_ENCRYPTION_KEY) is not set. Set the key first (see DEPLOY.md section 4). Run backup now is disabled.</p>
                    @endif
                    @if ($queueStatus['driver'] === 'sync')
                        <p class="text-slate-600">Queue: sync - a manual backup runs right away.</p>
                    @elseif ($queueStatus['known'])
                        <p class="text-slate-600">Queue: database - {{ $queueStatus['pending'] }} backup job(s) waiting.</p>
                        @if ($queueStatus['stale'] > 0)
                            <p class="font-semibold text-red-700">{{ $queueStatus['stale'] }} backup job(s) waiting over 10 minutes - the queue worker may be down. No backup exists until a worker runs.</p>
                        @endif
                    @else
                        <p class="text-slate-600">Queue status unknown.</p>
                    @endif
                    @if ($lastBackup)
                        <p class="text-slate-600">Last backup: {{ $lastBackup->action === 'backup.completed' ? 'completed' : 'failed' }} {{ $lastBackup->created_at->format('d M Y, h:i A') }}.</p>
                    @else
                        <p class="text-slate-600">Last backup: none recorded yet.</p>
                    @endif
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">Database Backups</h3>
                        <p class="mt-0.5 text-sm text-slate-600">Nightly backup at 02:00, last 7 kept. Restore overwrites the live database and needs a second admin.</p>
                    </div>
                    <form method="POST" action="{{ route('backups.run') }}" class="shrink-0">
                        @csrf
                        <button type="submit" @if(! $backupKeySet) disabled @endif class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Run backup now</button>
                    </form>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse($backups as $b)
                        <div class="px-6 py-4 flex items-center justify-between gap-4">
                            <div>
                                {{-- R19: IT ko masked naam dikhta hai, asal naam sirf admin ko. --}}
                                <p class="font-semibold text-slate-900 text-sm">{{ $b['display_name'] }} @if($loop->first)<span class="ml-1 inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Latest</span>@endif</p>
                                <p class="text-sm text-slate-600">@php $size = $b['size']; $humanSize = $size >= 1073741824 ? number_format($size / 1073741824, 1).' GB' : ($size >= 1048576 ? number_format($size / 1048576, 1).' MB' : number_format($size / 1024, 1).' KB'); @endphp{{ $humanSize }} · {{ $b['modified']->format('d M Y, h:i A') }}</p>
                            </div>
                            <div class="flex items-center gap-3">
                                @if($canDownload)
                                {{-- Flow fix (2026-12-08): Restore seedha POST nahi karta - pehle GET confirm page khulta hai (password wahi confirm hota hai). Confirm ke baad intended() GET-redirect isi page par aata hai, is liye pehli click par 405 nahi. --}}
                                <a href="{{ route('backups.restore.confirm', $b['name']) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-amber-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-amber-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Request restore</a>
                                <span class="text-xs text-slate-500">Needs a second admin</span>
                                <a href="{{ route('backups.download', $b['name']) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm font-semibold text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Download</a>
                                @else
                                <span class="text-xs text-slate-500">Download: admin only</span>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="px-6 py-12 text-center">
                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M6 9.75l2.25-4.5m10.5 0L21 9.75M3.75 7.5h16.5M6.75 7.5h10.5" /></svg></span>
                            <p class="mt-3 text-sm font-semibold text-slate-900">No backups yet</p>
                            <p class="mt-1 text-sm text-slate-600">Run a backup now to create your first one.</p>
                            <form method="POST" action="{{ route('backups.run') }}" class="mt-4">
                                @csrf
                                <button type="submit" @if(! $backupKeySet) disabled @endif class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Run backup now</button>
                            </form>
                        </div>
                    @endforelse
                </div>
            </div>
            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">Back to Dashboard</a>
            </div>
        </div>
    </div>
</x-app-layout>
