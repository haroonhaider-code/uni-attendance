<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Departments
        </h1>
        <p class="mt-1 text-sm text-slate-600">Departments organise employees - each employee belongs to one department.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Round 4 P0 #14: no per-page success slot - the global flash slot in layouts/app.blade.php shows it once. --}}
            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                    <p class="text-sm text-slate-600">Departments that have employees cannot be deleted - move the employees first.</p>
                    {{-- Round 3 (Team 3 P2): Add/Edit/Delete are manage
                         actions - hidden from anyone without the gate
                         instead of showing controls that only 403. --}}
                    @can('manage-departments')
                    <a href="{{ route('departments.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">+ Add Department</a>
                    @endcan
                </div>

                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Name</th>
                            <th scope="col" class="hidden md:table-cell px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Code</th>
                            <th scope="col" class="hidden md:table-cell px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 tabular-nums">Employees</th>
                            <th scope="col" class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($departments as $d)
                            <tr class="transition hover:bg-sky-50/50">
                                <td class="px-4 py-4 font-semibold text-slate-900"><a href="{{ route('departments.show', $d) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">{{ $d->name }}</a>
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $d->code ?? '-' }} &middot; {{ $d->employees_count }} employees</span>
                                </td>
                                <td class="hidden md:table-cell px-4 py-4 {{ $d->code ? 'text-slate-600' : 'italic text-slate-500' }}">{{ $d->code ?? '-' }}</td>
                                <td class="hidden md:table-cell px-4 py-4 text-right tabular-nums text-slate-600">{{ $d->employees_count }}</td>
                                <td class="px-4 py-4 text-right align-top">
                                    @can('manage-departments')
                                    <a href="{{ route('departments.edit', $d) }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sky-700 hover:text-sky-700 underline mr-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Edit</a>
                                    @if($d->employees_count > 0)
                                        <span class="text-slate-500">Delete</span> <span class="ml-1 inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-300">Has employees</span>
                                    @else
                                    <form method="POST" action="{{ route('departments.destroy', $d) }}" class="inline" data-confirm="Delete department {{ $d->name }}? It has no employees. This cannot be undone.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="inline-flex min-h-11 items-center px-1 -mx-1 text-red-600 hover:text-red-700 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Delete</button>
                                    </form>
                                    @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No departments yet</p>
                                    <p class="mt-1 text-sm text-slate-600">Add your first department to organise employees.</p>
                                    @can('manage-departments')
                                    <a href="{{ route('departments.create') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 mt-4">Add Department</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>

                <div class="mt-4">
                    {{ $departments->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
