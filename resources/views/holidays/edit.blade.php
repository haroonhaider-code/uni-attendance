<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Edit Holiday - {{ $holiday->name }} ({{ \Carbon\Carbon::parse($holiday->date)->format('d M Y') }})
        </h1>
        <p class="mt-1 text-sm text-slate-600">Change the holiday date or name.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm p-6">

                @if ($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl mb-4" role="alert">
                        <ul class="list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('holidays.update', $holiday) }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <p class="text-xs text-slate-600">* Required</p>

                    <div>
                        <label for="date" class="block text-sm font-medium text-slate-700">Date *</label>
                        <input type="date" id="date" name="date" value="{{ old('date', $holiday->date ? \Carbon\Carbon::parse($holiday->date)->format('Y-m-d') : '') }}" required class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('date') aria-invalid="true" aria-describedby="date-error" @enderror>
                        <x-input-error id="date-error" :messages="$errors->get('date')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="name" class="block text-sm font-medium text-slate-700">Name *</label>
                        <input type="text" id="name" name="name" value="{{ old('name', $holiday->name) }}" required maxlength="255" class="mt-1 block w-full border-slate-400 focus:border-sky-600 focus:ring-sky-600 rounded-lg shadow-sm min-h-11" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                        <x-input-error id="name-error" :messages="$errors->get('name')" class="mt-1 w-full" />
                    </div>

                    @if (session('holiday_update_confirm') && (int) session('holiday_update_confirm.id') === (int) $holiday->id)
                        <label class="flex items-start gap-2 text-sm text-slate-700">
                            <input type="checkbox" name="confirm_update" value="1" required class="mt-1">
                            <span>I understand this date move changes past working-day counts. Move it anyway.</span>
                        </label>
                    @endif

                    <div class="flex gap-3">
                        <x-primary-button>Update Holiday</x-primary-button>
                        {{-- F55: Cancel dabane par wahi year khule jo dekh rahe thay (query year, warna is holiday ka year) - warna index hamesha current year par wapas jata tha. --}}
                        <a href="{{ route('holidays.index', ['year' => request('year', \Carbon\Carbon::parse($holiday->date)->format('Y'))]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Cancel</a>
                    </div>
                </form>

            </div>
        </div>
    </div>
</x-app-layout>
