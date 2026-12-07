<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Holidays - {{ $year }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">Public holidays are non-working days - excluded from leave and report counts.</p>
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

            {{-- P2-09: two-step delete for a holiday already used by
                 approved leaves / past reports. The controller refuses
                 the first delete and flashes these counts; this banner
                 is the only place the confirmed delete can be sent
                 (confirm_delete=1). --}}
            @if(session('holiday_delete_confirm'))
                @php $hdc = session('holiday_delete_confirm'); @endphp
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700">
                    <p class="font-semibold text-slate-900">Delete used holiday {{ $hdc['name'] }} ({{ \Carbon\Carbon::parse($hdc['date'])->format('d M Y') }})?</p>
                    <p class="mt-1">{{ $hdc['approved_leaves'] }} approved leave(s) cover this date{{ $hdc['past'] ? ', and the date is in the past, so past monthly reports already counted it as a non-working day' : '' }}. Deleting it changes past working-day / absent counts, while the balance days those leaves consumed stay as they were.</p>
                    <form method="POST" action="{{ route('holidays.destroy', $hdc['id']) }}" class="mt-3 inline">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="confirm_delete" value="1">
                        <button type="submit" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-red-700 shadow-sm ring-1 ring-inset ring-red-300 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500">Yes, delete this used holiday</button>
                    </form>
                    <a href="{{ route('holidays.index', ['year' => \Carbon\Carbon::parse($hdc['date'])->year]) }}" class="ml-3 text-sm font-semibold text-slate-700 underline">Keep it</a>
                </div>
            @endif

            <form method="GET" action="{{ route('holidays.index') }}" class="flex flex-wrap items-center gap-2">
                <label for="year" class="text-sm font-medium text-slate-700">Year</label>
                <input id="year" type="number" name="year" value="{{ $year }}" min="2020" max="2100" class="w-28 rounded-lg border-slate-300 text-sm shadow-sm focus:border-sky-500 focus:ring-sky-500">
                <button type="submit" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Show</button>
                @can('manage-holidays')
                <a href="{{ route('holidays.create', ['year' => $year]) }}" class="inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Add Holiday</a>
                @endcan
            </form>

            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Date</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Day</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Name</th>
                                <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($holidays as $holiday)
                                <tr class="hover:bg-slate-50">
                                    <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ \Carbon\Carbon::parse($holiday->date)->format('d M Y') }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ \Carbon\Carbon::parse($holiday->date)->format('l') }}</td>
                                    <td class="px-6 py-4 text-slate-600">{{ $holiday->name }}</td>
                                    <td class="text-right whitespace-nowrap px-6 py-4">
                                        @can('manage-holidays')
                                        <a href="{{ route('holidays.edit', ['holiday' => $holiday, 'year' => $year]) }}" class="text-sky-700 hover:text-sky-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Edit</a>
                                        <form method="POST" action="{{ route('holidays.destroy', $holiday) }}" class="inline" onsubmit="return confirm('Delete holiday {{ $holiday->name }} ({{ \Carbon\Carbon::parse($holiday->date)->format('d M Y') }})?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Delete</button>
                                        </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-6 py-12 text-center">
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No holidays in {{ $year }}</p>
                                        <p class="mt-1 text-sm text-slate-600">Add the year's public holidays so leave and report counts skip them.</p>
                                        @can('manage-holidays')
                                        <a href="{{ route('holidays.create', ['year' => $year]) }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Holiday</a>
                                        @endcan
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
