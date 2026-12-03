<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-900 leading-tight">
            Shifts
        </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl">
                    {{ session('success') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                    <p class="text-sm text-slate-600">Shifts jin mein employees hain, unhe delete nahi kiya ja sakta — pehle employees ko move karein.</p>
                    <a href="{{ route('shifts.create') }}" class="bg-sky-600 text-white px-4 py-2 rounded-lg text-sm font-semibold text-center shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">+ Add Shift</a>
                </div>

                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Name</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Start</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Late After</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Min Exit</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">End</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Grace</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Night</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Employees</th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($shifts as $s)
                            <tr class="transition hover:bg-sky-50/50">
                                <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $s->name }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->start_time }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->late_time }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->min_exit_time }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->end_time }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->grace_minutes ?? 0 }} min</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->is_night_shift ? 'Yes' : 'No' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $s->employees_count }}</td>
                                <td class="text-right whitespace-nowrap px-6 py-4">
                                    <a href="{{ route('shifts.edit', $s) }}" class="text-sky-600 hover:text-sky-700 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Edit</a>
                                    @if($s->employees_count > 0)
                                        <span class="text-slate-400 underline cursor-not-allowed" title="Delete nahi ho sakta — is shift mein {{ $s->employees_count }} employee(s) hain. Pehle unhe kisi aur shift mein move karein.">Delete</span>
                                    @else
                                    <form method="POST" action="{{ route('shifts.destroy', $s) }}" class="inline" onsubmit="return confirm('Delete shift {{ $s->name }}? Is mein koi employee nahi hai. This cannot be undone.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Delete</button>
                                    </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="px-6 py-12 text-center">
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No shifts yet</p>
                                    <p class="mt-1 text-sm text-slate-600">Add your first shift to set working hours.</p>
                                    <a href="{{ route('shifts.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Shift</a>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>

                <div class="mt-4">
                    {{ $shifts->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
