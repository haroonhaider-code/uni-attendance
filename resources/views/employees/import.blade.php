<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h2 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            {{ __('Import Employees') }}
        </h2>
        <p class="mt-1 text-sm text-slate-600">Add many employees at once from a CSV file - for example a sheet the company already has. Nothing is created until you preview and confirm.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if ($errors->any())
                <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <h3 class="text-lg font-semibold text-slate-900">1. Download the template</h3>
                <p class="mt-1 text-sm text-slate-600">The template has exactly the columns the import reads, in this order. Fill one employee per row - do not change the header.</p>
                <div class="mt-3">
                    <a href="{{ route('employees.import.template') }}" class="inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Download template (CSV)</a>
                </div>
                <div class="mt-4 overflow-x-auto rounded-lg bg-slate-50 ring-1 ring-inset ring-slate-200">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs font-semibold uppercase tracking-wider text-slate-600">
                                <th scope="col" class="px-4 py-2">Column</th>
                                <th scope="col" class="px-4 py-2">What to put</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            <tr><td class="px-4 py-2 font-mono text-xs">employee_id</td><td class="px-4 py-2">Required - the employee's ID (e.g. 7044). Must not already exist.</td></tr>
                            <tr><td class="px-4 py-2 font-mono text-xs">name</td><td class="px-4 py-2">Required - full name.</td></tr>
                            <tr><td class="px-4 py-2 font-mono text-xs">email</td><td class="px-4 py-2">Optional - must be a valid email and not already used.</td></tr>
                            <tr><td class="px-4 py-2 font-mono text-xs">designation</td><td class="px-4 py-2">Optional - e.g. Assistant, Lecturer.</td></tr>
                            <tr><td class="px-4 py-2 font-mono text-xs">department</td><td class="px-4 py-2">Optional - department NAME as it appears in the system (not its number). Must already exist.</td></tr>
                            <tr><td class="px-4 py-2 font-mono text-xs">shift</td><td class="px-4 py-2">Optional - shift NAME as it appears in the system. Must already exist.</td></tr>
                            <tr><td class="px-4 py-2 font-mono text-xs">role</td><td class="px-4 py-2">Optional - employee, hr, it, department_manager, admin or super_admin. Blank means employee.</td></tr>
                            <tr><td class="px-4 py-2 font-mono text-xs">joining_date</td><td class="px-4 py-2">Optional - YYYY-MM-DD, not in the future.</td></tr>
                            <tr><td class="px-4 py-2 font-mono text-xs">date_of_birth</td><td class="px-4 py-2">Optional - YYYY-MM-DD, before today.</td></tr>
                            <tr><td class="px-4 py-2 font-mono text-xs">category</td><td class="px-4 py-2">Optional - Faculty or Staff.</td></tr>
                            <tr><td class="px-4 py-2 font-mono text-xs">campus</td><td class="px-4 py-2">Optional - blank means CFD Campus.</td></tr>
                            <tr><td class="px-4 py-2 font-mono text-xs">specialization</td><td class="px-4 py-2">Optional - e.g. Computing.</td></tr>
                            <tr><td class="px-4 py-2 font-mono text-xs">is_active</td><td class="px-4 py-2">Optional - yes or no. Blank means yes.</td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 text-sm text-slate-600">Duplicates are never overwritten: a row whose employee ID or email already exists is skipped and listed on the preview. Imported employees get their default leave balances for this year automatically. No login accounts are created - logins stay a separate step (Users &rarr; Create User).</p>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <h3 class="text-lg font-semibold text-slate-900">2. Upload the filled file</h3>
                <form method="POST" action="{{ route('employees.import.preview') }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <p class="text-sm font-medium text-slate-700">Mode</p>
                        <div class="mt-1 flex flex-wrap gap-4 text-sm text-slate-700">
                            <label class="inline-flex items-center gap-2"><input type="radio" name="mode" value="add" checked class="h-4 w-4 border-slate-300 text-sky-700 focus:ring-sky-500"> Add new only</label>
                            <label class="inline-flex items-center gap-2"><input type="radio" name="mode" value="update" class="h-4 w-4 border-slate-300 text-sky-700 focus:ring-sky-500"> Update existing</label>
                        </div>
                        <p class="mt-1 text-sm text-slate-600">Update matches by employee ID. Blank fields keep the old value.</p>
                    </div>
                    <div>
                        <label for="file" class="block text-sm font-medium text-slate-700">CSV file (max 2 MB)</label>
                        <input type="file" id="file" name="file" accept=".csv,text/csv" required class="mt-1 block w-full text-sm text-slate-700 file:mr-4 file:rounded-lg file:border-0 file:bg-sky-700 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    </div>
                    <div class="flex items-center gap-4">
                        <x-primary-button>{{ __('Preview import') }}</x-primary-button>
                        <a href="{{ route('employees.index') }}" class="text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 rounded">Back to Employees</a>
                    </div>
                </form>
            </div>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <h3 class="text-lg font-semibold text-slate-900">3. Upload photos in bulk</h3>
                <p class="mt-1 text-sm text-slate-600">Name each file as the employee ID, e.g. 7044.jpg.</p>
                @if (session('photo_summary'))
                    @php $photoSummary = session('photo_summary'); @endphp
                    <div class="mt-4 space-y-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700" role="status">
                        @if (! empty($photoSummary['attached']))
                            <div>
                                <p class="font-semibold">Attached ({{ count($photoSummary['attached']) }}):</p>
                                <ul class="mt-1 list-disc list-inside">
                                    @foreach (array_slice($photoSummary['attached'], 0, 20) as $attachedPhoto)
                                        <li>{{ $attachedPhoto['employee_id'] }}@if (! empty($attachedPhoto['name'])) ({{ $attachedPhoto['name'] }})@endif</li>
                                    @endforeach
                                </ul>
                                @if (count($photoSummary['attached']) > 20)
                                    <p class="mt-1">+{{ count($photoSummary['attached']) - 20 }} more</p>
                                @endif
                            </div>
                        @endif
                        @if (! empty($photoSummary['staged']))
                            <div>
                                <p class="font-semibold">Staged, no employee yet ({{ count($photoSummary['staged']) }}):</p>
                                <ul class="mt-1 list-disc list-inside">
                                    @foreach (array_slice($photoSummary['staged'], 0, 20) as $stagedPhoto)
                                        <li>{{ $stagedPhoto['employee_id'] }}</li>
                                    @endforeach
                                </ul>
                                @if (count($photoSummary['staged']) > 20)
                                    <p class="mt-1">+{{ count($photoSummary['staged']) - 20 }} more</p>
                                @endif
                            </div>
                        @endif
                        @if (! empty($photoSummary['invalid']))
                            <div>
                                <p class="font-semibold">Skipped ({{ count($photoSummary['invalid']) }}):</p>
                                <ul class="mt-1 list-disc list-inside">
                                    @foreach (array_slice($photoSummary['invalid'], 0, 20) as $invalidPhoto)
                                        <li>{{ $invalidPhoto['file'] }}: {{ $invalidPhoto['reason'] }}</li>
                                    @endforeach
                                </ul>
                                @if (count($photoSummary['invalid']) > 20)
                                    <p class="mt-1">+{{ count($photoSummary['invalid']) - 20 }} more</p>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif
                <form method="POST" action="{{ route('employees.import.photos') }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                    @csrf
                    <div>
                        <label for="photos" class="block text-sm font-medium text-slate-700">Photos (max 200, 2 MB each)</label>
                        <input type="file" id="photos" name="photos[]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple required class="mt-1 block w-full text-sm text-slate-700 file:mr-4 file:rounded-lg file:border-0 file:bg-sky-700 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">
                    </div>
                    <div>
                        <x-primary-button>{{ __('Upload photos') }}</x-primary-button>
                    </div>
                </form>
            </div>

        </div>
    </div>
</x-app-layout>
