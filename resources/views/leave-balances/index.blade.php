<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-900 leading-tight">
            Leave Entitlements — {{ $year }}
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

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <p class="text-sm text-slate-600">Har employee ke liye har leave type ki <strong class="text-slate-900">entitled days</strong> yahan se badli ja sakti hain (default: Casual 15 · Earned 10 · Sick 10). <strong class="text-slate-900">Used</strong> days yahan se nahi badalte — wo sirf leave approve / reject / cancel hone par badalte hain. Har change audit log mein likhi jati hai.</p>

                <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Employee</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Type</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Entitled (days)</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Used</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Remaining</th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-500"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($employees as $employee)
                            @foreach(['casual' => 'Casual', 'earned' => 'Earned', 'sick' => 'Sick'] as $type => $label)
                                @php $b = $balances->get($employee->id)?->firstWhere('type', $type); @endphp
                                <tr class="transition hover:bg-sky-50/50">
                                    <td class="whitespace-nowrap px-6 py-4">
                                        <p class="font-semibold text-slate-900">{{ $employee->name }}</p>
                                        <p class="text-xs text-slate-600">ID {{ $employee->employee_id }}</p>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $label }}</td>
                                    @if($b)
                                    <td class="whitespace-nowrap px-6 py-4">
                                        <form method="POST" action="{{ route('leave-balances.update', $b) }}" class="flex items-center gap-2">
                                            @csrf
                                            @method('PATCH')
                                            <label for="entitled-{{ $b->id }}" class="sr-only">Entitled days for {{ $employee->name }} — {{ $label }}</label>
                                            <input id="entitled-{{ $b->id }}" type="number" name="entitled" value="{{ old('entitled', $b->entitled) }}" min="0" max="365" required aria-label="Entitled days for {{ $employee->name }} — {{ $label }}" class="w-20 border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm text-sm py-1 px-2">
                                            <button type="submit" class="text-sky-700 hover:text-sky-800 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Save</button>
                                        </form>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $b->used }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $b->remaining() }}</td>
                                    <td></td>
                                    @else
                                    <td colspan="4" class="whitespace-nowrap px-6 py-4 text-slate-600">No balance row — run <code>php artisan db:seed</code>.</td>
                                    @endif
                                </tr>
                            @endforeach
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center">
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No active employees yet</p>
                                    <p class="mt-1 text-sm text-slate-600">Add an employee first — their default balances are created automatically.</p>
                                    <a href="{{ route('employees.create') }}" class="mt-4 inline-flex items-center rounded-lg bg-sky-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Add Employee</a>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>

                <div class="mt-4">
                    <a href="{{ route('leaves.index') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Leaves</a>
                </div>
            </div>

        </div>
    </div>
</x-app-layout>
