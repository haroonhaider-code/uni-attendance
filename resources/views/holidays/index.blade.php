<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Holidays - {{ $year }}
        </h1>
        <p class="mt-1 text-sm text-slate-600">Public holidays are non-working days - excluded from leave and report counts.</p>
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
                        <x-danger-button>Yes, delete this used holiday</x-danger-button>
                    </form>
                    <a href="{{ route('holidays.index', ['year' => \Carbon\Carbon::parse($hdc['date'])->year]) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 ml-3 text-sm font-semibold text-slate-700 underline rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600">Keep it</a>
                </div>
            @endif

            <form method="GET" action="{{ route('holidays.index') }}" class="flex flex-wrap items-center gap-2">
                <label for="year" class="text-sm font-medium text-slate-700">Year</label>
                <input id="year" type="number" name="year" value="{{ $year }}" min="2020" max="2100" class="w-28 rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 min-h-11">
                <x-primary-button>Filter</x-primary-button>
                @if(request()->filled('year'))
                    <a href="{{ route('holidays.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                @endif
                @can('manage-holidays')
                <a href="{{ route('holidays.create', ['year' => $year]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">+ Add Holiday</a>
                @endcan
            </form>

            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Date</th>
                                <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Day</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Name</th>
                                <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            @forelse($holidays as $holiday)
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-4 font-semibold text-slate-900">{{ \Carbon\Carbon::parse($holiday->date)->format('d M Y') }}
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ \Carbon\Carbon::parse($holiday->date)->format('l') }}</span>
                                </td>
                                    <td class="hidden md:table-cell px-4 py-4 text-slate-600">{{ \Carbon\Carbon::parse($holiday->date)->format('l') }}</td>
                                    <td class="px-4 py-4 text-slate-600">{{ $holiday->name }}</td>
                                    <td class="px-4 py-4 text-right align-top">
                                        @can('manage-holidays')
                                        <a href="{{ route('holidays.edit', ['holiday' => $holiday, 'year' => $year]) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-800 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Edit</a>
                                        <form method="POST" action="{{ route('holidays.destroy', $holiday) }}" class="inline" data-confirm="Delete holiday {{ $holiday->name }} ({{ \Carbon\Carbon::parse($holiday->date)->format('d M Y') }})?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Delete</button>
                                        </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-4 py-12 text-center">
                                        <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" /></svg></span>
                                        <p class="mt-3 text-sm font-semibold text-slate-900">No holidays in {{ $year }}</p>
                                        <p class="mt-1 text-sm text-slate-600">Add the year's public holidays so leave and report counts skip them.</p>
                                        @can('manage-holidays')
                                        <a href="{{ route('holidays.create', ['year' => $year]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Add Holiday</a>
                                        @endcan
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
