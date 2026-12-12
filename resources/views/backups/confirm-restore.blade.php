<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('backups.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Backups</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Confirm Restore
        </h1>
        <p class="mt-1 text-sm text-slate-600">Check the file, then send the restore request.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">Restore this backup?</h3>
                    <p class="mt-0.5 text-sm text-slate-600">{{ $file }}</p>
                </div>
                <div class="px-6 py-5 space-y-3">
                    <p class="text-sm text-slate-600">This only sends a restore request. Nothing is restored until a second admin approves it in the queue.</p>
                    <p class="text-sm text-slate-600">After approval, the live database is overwritten from this file. The restore first takes a safety copy.</p>
                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <form method="POST" action="{{ route('backups.restore', $file) }}" class="inline">
                            @csrf
                            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-amber-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-amber-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">Request restore</button>
                        </form>
                        <a href="{{ route('backups.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Cancel</a>
                    </div>
                </div>
            </div>
            <div>
                <a href="{{ route('backups.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">Back to Backups</a>
            </div>
        </div>
    </div>
</x-app-layout>
