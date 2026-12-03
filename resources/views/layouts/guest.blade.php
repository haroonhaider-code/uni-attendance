<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Uni Attendance | FAST NUCES CFD</title>
        <link rel="icon" type="image/png" href="{{ asset('images/fast-nuces-logo.png') }}">

        <!-- No external font CDN: this is an on-premise LAN system and
             must work fully offline. System font stack (tailwind font-sans). -->

        <!-- Scripts -->
        {{-- P1 Frontend: unguarded @vite 500s on a fresh checkout (or any
             server where `npm run build` has not run yet — public/build
             is gitignored). Guard like welcome.blade.php: serve the page
             unstyled rather than crashing when the manifest is absent. --}}
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
    </head>
    <body class="font-sans text-slate-900 antialiased">
        <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-gradient-to-b from-sky-50 via-slate-100 to-slate-100">
            <div class="flex flex-col items-center text-center px-4">
                <a href="/">
                    <img src="{{ asset('images/fast-nuces-logo.png') }}" alt="FAST NUCES logo" width="80" height="80" style="width:80px;height:80px;object-fit:contain;display:block" class="h-20 w-20 object-contain" />
                </a>
                <p class="mt-4 text-xl font-extrabold tracking-tight text-slate-900">FAST NUCES</p>
                <p class="mt-1 text-[13px] leading-snug text-slate-600">National University of Computer and Emerging Sciences</p>
                <span class="mt-3 inline-flex items-center rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-200">Chiniot-Faisalabad Campus (CFD)</span>
            </div>

            <div class="w-full sm:max-w-md mt-6 overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-slate-200/60">
                <div class="h-1 bg-gradient-to-r from-sky-500 via-[#0093DD] to-[#16498C]"></div>
                <div class="px-6 py-8 sm:px-8">
                    <p class="text-center text-lg font-bold text-slate-900">Biometric Attendance System</p>
                    <p class="mt-1 text-center text-sm text-slate-500">Staff &amp; faculty check-in / check-out</p>
                    <div class="my-6 border-t border-slate-200"></div>
                    {{ $slot }}
                </div>
            </div>

            <p class="mt-6 px-4 text-center text-xs text-slate-500">For authorised staff use only &middot; FAST NUCES &mdash; CFD Campus</p>
        </div>
    </body>
</html>
