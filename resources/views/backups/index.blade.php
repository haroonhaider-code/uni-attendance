<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Backups
        </h2>
        <p class="mt-1 text-sm text-slate-600">Nightly database backups - download, restore, and retention.</p>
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

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">Database Backups</h3>
                        <p class="mt-0.5 text-sm text-slate-600">Nightly backup runs at 02:00, last 7 kept. Downloads and restores are audit-logged. Restore overwrites the live database (a safety copy is taken first) - a restore now needs a SECOND admin's approval: clicking Restore below only sends the request to the approvals queue. There is no delete button here on purpose - retention is owned by the backup command.</p>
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
                                <p class="font-semibold text-slate-900 text-sm">{{ $b['name'] }} @if($loop->first)<span class="ml-1 inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/30">Latest</span>@endif</p>
                                <p class="text-sm text-slate-600">@php $size = $b['size']; $humanSize = $size >= 1073741824 ? number_format($size / 1073741824, 1).' GB' : ($size >= 1048576 ? number_format($size / 1048576, 1).' MB' : number_format($size / 1024, 1).' KB'); @endphp{{ $humanSize }} · {{ $b['modified']->format('d M Y, h:i A') }}</p>
                            </div>
                            <div class="flex items-center gap-3">
                                <form method="POST" action="{{ route('backups.restore', $b['name']) }}" class="inline" onsubmit="return confirm('Send a restore request for {{ $b['name'] }}? A second admin must approve it before anything is restored over the LIVE database.');">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center rounded-lg bg-amber-600 px-3 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-amber-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500">Request restore</button>
                                </form>
                                <span class="text-xs text-slate-500">Needs a second admin</span>
                                <a href="{{ route('backups.download', $b['name']) }}" class="text-sm font-semibold text-sky-700 hover:text-sky-700">Download</a>
                            </div>
                        </div>
                    @empty
                        <div class="px-6 py-12 text-center">
                            <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M6 9.75l2.25-4.5m10.5 0L21 9.75M3.75 7.5h16.5M6.75 7.5h10.5" /></svg></span>
                            <p class="mt-3 text-sm font-semibold text-slate-900">No backups yet</p>
                            <p class="mt-1 text-sm text-slate-600">Run a backup now to create your first one.</p>
                            <form method="POST" action="{{ route('backups.run') }}" class="mt-4">
                                @csrf
                                <button type="submit" class="inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Run backup now</button>
                            </form>
                        </div>
                    @endforelse
                </div>
            </div>
            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline">Back to Dashboard</a>
            </div>
        </div>
    </div>
</x-app-layout>
