<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-900 leading-tight">
            Audit Log
        </h2>
                <p class="mt-1 text-sm text-slate-500">Append-only record of who changed what and when. Entries are never edited or deleted.</p>
            </h2>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">
                <p class="text-sm text-slate-600">Append-only record of who changed what and when. Entries are never edited or deleted from the app — there is no delete route for this log.</p>

                <form method="GET" action="{{ route('audit-logs.index') }}" class="mt-4 flex flex-wrap gap-2">
                    <label for="action" class="sr-only">Filter by action</label>
                    <select id="action" name="action" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm text-sm">
                        <option value="">All actions</option>
                        @foreach ($actions as $a)
                            <option value="{{ $a }}" {{ ($filters['action'] ?? '') === $a ? 'selected' : '' }}>{{ $a }}</option>
                        @endforeach
                    </select>
                    <label for="user_id" class="sr-only">Filter by user</label>
                    <select id="user_id" name="user_id" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm text-sm">
                        <option value="">All users</option>
                        @foreach ($users as $u)
                            <option value="{{ $u->id }}" {{ (string) ($filters['user_id'] ?? '') === (string) $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                    <label for="date" class="sr-only">Filter by date</label>
                    <input id="date" type="date" name="date" value="{{ $filters['date'] ?? '' }}" class="border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm text-sm">
                    <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Filter</button>
                    @if(! empty($filters['action']) || ! empty($filters['user_id']) || ! empty($filters['date']))
                        <a href="{{ route('audit-logs.index') }}" class="text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Clear</a>
                    @endif
                </form>

                <div class="overflow-x-auto mt-4">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">When</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">User</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Action</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">Record</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">What changed (old → new)</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">IP</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($logs as $log)
                            <tr class="transition hover:bg-slate-50">
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $log->created_at ? $log->created_at->format('d M Y, h:i A') : '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $log->user?->name ?? '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $log->action }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $log->auditable_type ? class_basename($log->auditable_type) . ' #' . $log->auditable_id : '—' }}</td>
                                <td class="px-6 py-4 text-slate-600">
                                    @php
                                        $old = is_array($log->old_values) ? $log->old_values : [];
                                        $new = is_array($log->new_values) ? $log->new_values : [];
                                        $format = function ($v) {
                                            if ($v === null) return '—';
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
                                        <span class="text-slate-500">—</span>
                                    @else
                                        <ul class="space-y-0.5">
                                            @foreach ($changed as $key => [$from, $to])
                                                <li><span class="font-semibold text-slate-900">{{ $key }}:</span> {{ \Illuminate\Support\Str::limit($format($from), 40) }} → {{ \Illuminate\Support\Str::limit($format($to), 40) }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-slate-600">{{ $log->ip_address ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center">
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
                <a href="{{ route('dashboard') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Dashboard</a>
            </div>

        </div>
    </div>
</x-app-layout>
