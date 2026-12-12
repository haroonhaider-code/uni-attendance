{{--
    leave-encashment/settings.blade.php - Year-End Settings (Admin + HR only).
    Encashment is OFF by default. Turning it ON only enables the report for
    that year - nothing is paid automatically, ever. The per-day rate is
    typed in by HR/Admin; it is never guessed from salary (this app holds
    no salary). Every save is audit-logged.
--}}
<x-app-layout>
    <x-slot name="header">
        <p class="text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            Year-End Settings - {{ $year }}
        </h1>
        <p class="mt-1 text-sm text-slate-600">Turn encashment on for the year, choose the types, the cap and the per-day rate.</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- F65: year yahin se badlo - pehle doosre saal ki settings ke liye report par wapas ja kar year badalna parta tha. --}}
            <form method="GET" action="{{ route('year-end-encashment.settings') }}" class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
                <label for="year-select" class="text-sm font-semibold text-slate-700">Settings for year</label>
                <select id="year-select" name="year" class="rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 min-h-11">
                    @for ($y = \Carbon\Carbon::now()->year - 1; $y <= \Carbon\Carbon::now()->year + 2; $y++)
                        <option value="{{ $y }}" {{ $y === (int) $year ? 'selected' : '' }}>{{ $y }}</option>
                    @endfor
                </select>
                {{-- UX review should-fix 27 (2026-12-12): saal badalte hi
                     auto-submit NAHI hota - keyboard se arrow dabate hi
                     form chal jata tha. Filter button ab hamesha dikhta
                     hai, sirf noscript mein NAHI. --}}
                <x-primary-button>Filter</x-primary-button>
                @if(request()->filled('year'))
                    <a href="{{ route('year-end-encashment.settings') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline self-center focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">Clear</a>
                @endif
            </form>

            <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="border-b border-slate-100 px-6 py-5">
                    <h3 class="text-lg font-semibold text-slate-900">Leave encashment - optional, off by default</h3>
                    <p class="mt-0.5 text-sm text-slate-600">Turning encashment ON only adds a report. Payment is marked by hand; never automatic.</p>
                </div>
                <form method="POST" action="{{ route('year-end-encashment.settings.update') }}" class="px-6 py-5 space-y-5">
                    @csrf
                    <input type="hidden" name="year" value="{{ $year }}">
                    <p class="text-xs text-slate-600">* Required</p>

                    <div class="flex items-start gap-3">
                        <input id="is_enabled" type="checkbox" name="is_enabled" value="1" @checked($setting['is_enabled']) class="mt-1 h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600" @error('is_enabled') aria-invalid="true" aria-describedby="is_enabled-error" @enderror>
                        <div>
                            <label for="is_enabled" class="text-sm font-medium text-slate-700">Encashment ON for {{ $year }}</label>
                            <p class="text-sm text-slate-600">When OFF, the report page shows no amounts and nothing can be marked Paid.</p>
                            <x-input-error id="is_enabled-error" :messages="$errors->get('is_enabled')" class="mt-1 w-full" />
                        </div>
                    </div>

                    <fieldset>
                        <legend class="text-sm font-medium text-slate-700">Encashable leave types</legend>
                        <p class="text-sm text-slate-600">Earned only, by default. Casual/sick lapse, so their encashable days are their unused days.</p>
                        <div class="mt-2 flex flex-wrap gap-4">
                            @foreach(['casual' => 'Casual', 'earned' => 'Earned', 'sick' => 'Sick'] as $type => $label)
                            <label class="inline-flex items-center gap-2 text-sm text-slate-700 min-h-11 cursor-pointer py-2">
                                <input type="checkbox" name="encashable_types[]" value="{{ $type }}" @checked(in_array($type, $setting['encashable_types'] ?? ['earned'], true)) class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                                {{ $label }}
                            </label>
                            @endforeach
                        </div>
                        <x-input-error id="encashable_types-error" :messages="$errors->get('encashable_types')" class="mt-1 w-full" />
                    </fieldset>

                    <div>
                        <label for="max_encashable_days" class="block text-sm font-medium text-slate-700">Max encashable days (per employee, across encashable types) *</label>
                        <input id="max_encashable_days" type="number" name="max_encashable_days" value="{{ old('max_encashable_days', $setting['max_encashable_days']) }}" min="0" max="365" step="0.5" required class="mt-1 w-32 rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 min-h-11" @error('max_encashable_days') aria-invalid="true" aria-describedby="max_encashable_days-error" @enderror>
                        <p class="mt-1 text-sm text-slate-600">Example: earned unused 12 days, carry 5, max 5 → encashable 5 days.</p>
                        <x-input-error id="max_encashable_days-error" :messages="$errors->get('max_encashable_days')" class="mt-1 w-full" />
                    </div>

                    <div>
                        <label for="rate_per_day" class="block text-sm font-medium text-slate-700">Encashment rate - Rs per day <span id="rate-required-star" class="{{ $setting['is_enabled'] ? '' : 'hidden' }}">*</span></label>
                        <input id="rate_per_day" type="number" name="rate_per_day" value="{{ old('rate_per_day', $setting['rate_per_day']) }}" min="0" max="999999.99" step="0.01" class="mt-1 w-48 rounded-lg border-slate-400 text-sm shadow-sm focus:border-sky-600 focus:ring-sky-600 min-h-11" @error('rate_per_day') aria-invalid="true" aria-describedby="rate_per_day-error" @enderror>
                        <p class="mt-1 text-sm text-slate-600">Typed in by HR/Admin. Required before encashment can be turned ON. Never guessed from salary.</p>
                        <x-input-error id="rate_per_day-error" :messages="$errors->get('rate_per_day')" class="mt-1 w-full" />
                    </div>
                    <script nonce="{{ $cspNonce ?? '' }}">
                        (function () {
                            var toggle = document.getElementById('is_enabled');
                            var star = document.getElementById('rate-required-star');
                            function sync() { if (star) star.classList.toggle('hidden', !(toggle && toggle.checked)); }
                            if (toggle) toggle.addEventListener('change', sync);
                            sync();
                        })();
                    </script>

                    <div class="flex flex-wrap items-center gap-3">
                        <x-primary-button>Save Year-End Settings</x-primary-button>
                        <a href="{{ route('year-end-encashment.index', ['year' => $year]) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50 self-center">Back to Encashment Report</a>
                    </div>
                </form>
            </section>

        </div>
    </div>
</x-app-layout>
