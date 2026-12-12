<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            {{ ($mode ?? 'add') === 'update' ? __('Update Preview') : __('Import Preview') }}
        </h1>
        @if (($mode ?? 'add') === 'update')
            <p class="mt-1 text-sm text-slate-600">File: <span class="font-semibold text-slate-900">{{ $filename }}</span>. Check the changes below, then confirm. Nothing has changed yet.</p>
        @else
            <p class="mt-1 text-sm text-slate-600">File: <span class="font-semibold text-slate-900">{{ $filename }}</span> - check the rows below, then confirm. Nothing has been created yet.</p>
        @endif
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3">
                    <p class="text-xs font-semibold uppercase tracking-wider text-emerald-700">{{ ($mode ?? 'add') === 'update' ? 'Ready to update' : 'Ready to import' }}</p>
                    <p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ $validCount }}</p>
                </div>
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3">
                    <p class="text-xs font-semibold uppercase tracking-wider text-amber-700">{{ ($mode ?? 'add') === 'update' ? 'Skipped (not updated)' : 'Skipped (duplicates)' }}</p>
                    <p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ count($skipped) }}</p>
                </div>
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3">
                    <p class="text-xs font-semibold uppercase tracking-wider text-red-700">Invalid rows</p>
                    <p class="mt-1 text-2xl font-bold tracking-tight text-slate-900">{{ count($invalid) }}</p>
                </div>
            </div>

            @if($skipped !== [])
                <div class="overflow-hidden rounded-xl border border-amber-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-4">
                        <h3 class="text-lg font-semibold text-slate-900">{{ ($mode ?? 'add') === 'update' ? 'Skipped (not updated)' : 'Skipped - already exists' }}</h3>
                        <p class="mt-0.5 text-sm text-slate-600">{{ ($mode ?? 'add') === 'update' ? 'These rows are NOT updated.' : 'These rows are NOT imported and the existing records are left exactly as they are.' }}</p>
                    </div>
                    <div class="divide-y divide-slate-100">
                        @foreach($skipped as $row)
                            @if (($mode ?? 'add') === 'update')
                                <div class="px-6 py-3 text-sm"><span class="font-semibold text-slate-900">{{ $row['employee_id'] ?: '(no ID)' }}</span>@if (! empty($row['name']))<span class="text-slate-600"> ({{ $row['name'] }})</span>@endif<span class="text-slate-600">: {{ $row['reason'] }}</span></div>
                            @else
                                <div class="px-6 py-3 text-sm"><span class="font-semibold text-slate-900">Row {{ $row['line'] }}</span><span class="text-slate-600"> - {{ $row['employee_id'] ?: '(no ID)' }}: {{ $row['reason'] }}</span></div>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif

            @if($invalid !== [])
                <div class="overflow-hidden rounded-xl border border-red-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-4">
                        <h3 class="text-lg font-semibold text-slate-900">Invalid - fix and re-upload</h3>
                        <p class="mt-0.5 text-sm text-slate-600">These rows are NOT imported. Fix them in the file and upload again.</p>
                    </div>
                    <div class="divide-y divide-slate-100">
                        @foreach($invalid as $row)
                            <div class="px-6 py-3 text-sm">
                                <span class="font-semibold text-slate-900">Row {{ $row['line'] }}</span><span class="text-slate-600"> - {{ $row['employee_id'] ?: '(no ID)' }}:</span>
                                <ul class="mt-1 list-disc pl-5 text-slate-700">
                                    @foreach($row['errors'] as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if (($mode ?? 'add') === 'update' && ($updates ?? []) !== [])
                <div class="overflow-hidden rounded-xl border border-emerald-200 bg-white shadow-sm">
                    <div class="border-b border-slate-100 px-6 py-4">
                        <h3 class="text-lg font-semibold text-slate-900">Will be updated</h3>
                        <p class="mt-0.5 text-sm text-slate-600">Only the fields listed below change. Blank fields keep the old value.</p>
                    </div>
                    <div class="divide-y divide-slate-100">
                        @foreach($updates as $row)
                            <div class="px-6 py-3 text-sm">
                                <p><span class="font-semibold text-slate-900">{{ $row['employee']->employee_id }}</span><span class="text-slate-600"> ({{ $row['employee']->name }})</span></p>
                                <ul class="mt-1 list-disc pl-5 text-slate-700">
                                    @foreach($row['changes'] as $change)
                                        <li>{{ $change['field'] }}: {{ $change['old'] }} → {{ $change['new'] }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if($validCount === 0)
                <div class="rounded-xl border border-slate-200 bg-slate-50 px-6 py-4 text-sm text-slate-700">{{ ($mode ?? 'add') === 'update' ? 'No rows are ready to update. Fix the file and upload again.' : 'No rows are ready to import - fix the file and upload again.' }}</div>
            @endif

            <div class="flex flex-wrap items-center gap-3">
                @if($validCount > 0)
                    <form method="POST" action="{{ route('employees.import.confirm') }}">
                        @csrf
                        <x-primary-button>{{ ($mode ?? 'add') === 'update' ? 'Confirm update of '.$validCount.' employee(s)' : 'Confirm - import '.$validCount.' employee(s)' }}</x-primary-button>
                    </form>
                @endif
                <a href="{{ route('employees.import') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50">Upload a different file</a>
                <a href="{{ route('employees.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
            </div>

        </div>
    </div>
</x-app-layout>
