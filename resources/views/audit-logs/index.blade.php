<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Audit Trail
        </h1>
        <p class="mt-1 text-sm text-slate-600">Append-only record of who changed what and when - entries are never edited or deleted.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <form method="GET" action="{{ route('audit-logs.index') }}" class="mt-4 flex flex-wrap gap-2">
                    <label for="action" class="sr-only">Filter by action</label>
                    <select id="action" name="action" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm text-sm min-h-11">
                        <option value="">All actions</option>
                        @foreach ($actions as $a)
                            <option value="{{ $a }}" {{ ($filters['action'] ?? '') === $a ? 'selected' : '' }}>{{ $a }}</option>
                        @endforeach
                    </select>
                    <label for="user_id" class="sr-only">Filter by user</label>
                    <select id="user_id" name="user_id" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm text-sm min-h-11">
                        <option value="">All users</option>
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}" {{ (string) ($filters['user_id'] ?? '') === (string) $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                    {{-- Audit Trail report (Haroon, 2026-12-04): record-type
                         filter (Employee / Leave / Device / User / ...) so an
                         auditor can see everything that happened to one kind
                         of record, and a date RANGE instead of one day only. --}}
                    <label for="record_type" class="sr-only">Filter by record type</label>
                    <select id="record_type" name="record_type" class="border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm text-sm min-h-11">
                        <option value="">All record types</option>
                        @foreach ($recordTypes as $type => $label)
                            <option value="{{ $type }}" {{ ($filters['record_type'] ?? '') === $type ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                    <div>
                        <label for="date" class="block text-xs font-semibold text-slate-600">Date</label>
                        <input id="date" type="date" name="date" value="{{ $filters['date'] ?? '' }}" class="mt-0.5 border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm text-sm min-h-11">
                    </div>
                    <div>
                        <label for="date_from" class="block text-xs font-semibold text-slate-600">From</label>
                        <input id="date_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="mt-0.5 border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm text-sm min-h-11">
                    </div>
                    <div>
                        <label for="date_to" class="block text-xs font-semibold text-slate-600">To</label>
                        <input id="date_to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="mt-0.5 border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm text-sm min-h-11">
                    </div>
                    <p class="w-full text-xs text-slate-600">Date must fall inside the From-To range when both are set.</p>
                    <x-primary-button>Filter</x-primary-button>
                    @if(! empty($filters['action']) || ! empty($filters['user_id']) || ! empty($filters['date']) || ! empty($filters['date_from']) || ! empty($filters['date_to']) || ! empty($filters['record_type']))
                        <a href="{{ route('audit-logs.index') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                    @endif
                    {{-- CSV export: downloads exactly the filtered list on
                         screen (same filters, same gate) - the report an
                         auditor can file or print. --}}
                    <a href="{{ route('audit-logs.csv', array_filter($filters)) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Export CSV</a>
                </form>

                {{-- Phone par secondary columns hidden md:table-cell se chhupte hain taake
                     table side-scroll na kare; un ki maloomat primary cell ki md:hidden
                     doosri line mein hai. Desktop par poori table hai. Ye sirf dikhawa
                     hai, koi data ya action phone par ghayab nahi hota. --}}
                <div class="overflow-x-auto mt-4">
                <table class="min-w-full max-md:table-fixed max-md:[&_td]:[overflow-wrap:anywhere] max-md:[&_td_.rounded-full]:[overflow-wrap:normal] divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">When</th>
                            <th scope="col" class="hidden md:table-cell px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">User</th>
                            <th scope="col" class="px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Action</th>
                            <th scope="col" class="hidden md:table-cell px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Record</th>
                            <th scope="col" class="px-3 py-3 sm:px-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">What changed (old → new)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($logs as $log)
                            <tr class="transition hover:bg-slate-50">
                                <td class="px-3 py-4 sm:px-4 {{ $log->created_at ? 'text-slate-600' : 'italic text-slate-500' }}">{{ $log->created_at ? $log->created_at->format('d M Y, h:i A') : 'Not set' }}@if($log->ip_address)<span class="block text-xs">IP {{ $log->ip_address }}</span>@endif
                                    <span class="mt-1 block text-xs font-normal text-slate-600 md:hidden">{{ $log->user?->name ?? 'System' }} &middot; {{ $log->auditable_type ? class_basename($log->auditable_type) . ' #' . $log->auditable_id : '-' }}</span>
                                </td>
                                <td class="hidden md:table-cell px-3 py-4 sm:px-4 {{ $log->user ? 'text-slate-600' : 'italic text-slate-500' }}">{{ $log->user?->name ?? 'System' }}</td>
                                <td class="px-3 py-4 sm:px-4 font-semibold text-slate-900">{{ $log->action }}</td>
                                <td class="hidden md:table-cell px-3 py-4 sm:px-4 text-slate-600">{{ $log->auditable_type ? class_basename($log->auditable_type) . ' #' . $log->auditable_id . (($log->auditable_type === \App\Models\Employee::class && isset($employeeNames[(int) $log->auditable_id])) ? ' (' . $employeeNames[(int) $log->auditable_id] . ')' : '') : '-' }}</td>
                                <td class="break-words px-3 py-4 sm:px-4 text-slate-600">
                                    @php
                                        $old = is_array($log->old_values) ? $log->old_values : [];
                                        $new = is_array($log->new_values) ? $log->new_values : [];
                                        $format = function ($v) {
                                            // Null ka matlab khali field hai, "set nahi hua" nahi - is liye "-" hai.
                                            if ($v === null) return '-';
                                            if (is_bool($v)) return $v ? 'yes' : 'no';
                                            if (is_array($v)) return json_encode($v);
                                            return (string) $v;
                                        };
                                        $changed = [];
                                        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $key) {
                                            if (($old[$key] ?? null) !== ($new[$key] ?? null)) {
                                                $changed[$key] = [$old[$key] ?? null, $new[$key] ?? null];
                                            }
                                        }
                                    @endphp
                                    @if(empty($changed))
                                        {{-- C1: koi field change na ho to "Not set" ghalat hai - data missing nahi, bas kuch badla nahi. --}}
                                        <span class="italic text-slate-500">-</span>
                                    @else
                                        <ul class="space-y-0.5">
                                            @foreach ($changed as $key => [$from, $to])
                                                <li><span class="font-semibold text-slate-900">{{ $key }}:</span> {{ \Illuminate\Support\Str::limit($format($from), 40) }} → {{ \Illuminate\Support\Str::limit($format($to), 40) }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-12 text-center">
                                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-slate-100 text-slate-600"><svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5L12 3 4 7.5v9L12 21l8-4.5v-9zM12 12L4 7.5M12 12l8-4.5M12 12v9" /></svg></span>
                                    <p class="mt-3 text-sm font-semibold text-slate-900">No audit entries yet</p>
                                    <p class="mt-1 text-sm text-slate-600">Entries appear here when employees, devices, leaves or punches are created, changed or deleted.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                </div>

                <div class="mt-4">
                    {{ $logs->links() }}
                </div>
            </div>

            <div>
                <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
