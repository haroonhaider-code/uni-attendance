<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Attendance | FAST NUCES CFD</title>
        <link rel="icon" type="image/png" href="{{ asset('images/fast-nuces-logo.png') }}">

        <!-- No external font CDN: this is an on-premise LAN system and
             must work fully offline. System font stack (tailwind font-sans). -->

        <!-- Scripts -->
        {{-- Master Report 8 P1-15 (same as layouts/app): NO file_exists
             guard around @vite any more. The guard served the login
             page unstyled (and silently broken - no CSS, no Alpine)
             instead of telling anyone the build was missing. A
             missing build now throws ViteManifestNotFoundException,
             which bootstrap/app.php renders as the friendly 503
             build-missing page (and the same for a stale public/hot
             file). --}}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-slate-900 antialiased">
        {{-- UX review (2026-12-12) sirf teen chhoti theek: title h1
             (should-fix 12), card ke dono taraf phone par jagah
             (nice-to-have 37 - pehle card screen ke kinaron ko
             chhoota tha), aur neeche dark navy footer patti
             (should-fix 25, app footer jaisi). Login ka design
             NAHI badla - wohi card, wohi rang, wohi tartib. Submit
             par buttons band karna + "Saving..." app.js ka ek hi
             handler karta hai jo yahan bhi chalta hai (should-fix
             14), is liye login do dafa submit NAHI hota. --}}
        <div class="min-h-screen flex flex-col bg-slate-100">
            <div class="flex flex-1 flex-col items-center justify-center px-4 py-10">
            <div class="flex flex-col items-center text-center px-4">
                <a href="/">
                    <img src="{{ asset('images/fast-nuces-logo.png') }}" alt="FAST NUCES logo" width="80" height="80" class="h-20 w-20 object-contain" />
                </a>
                <p class="mt-4 text-xl font-extrabold tracking-tight text-slate-900">FAST NUCES</p>
                <p class="mt-1 text-sm leading-snug text-slate-600">National University of Computer and Emerging Sciences</p>
                <span class="mt-3 inline-flex items-center rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-200">Chiniot-Faisalabad Campus (CFD)</span>
            </div>

            <div class="w-full sm:max-w-md mt-6 overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-slate-200/60">
                <div class="h-1 bg-sky-700"></div>
                <div class="px-6 py-8 sm:px-8">
                    <h1 class="text-center text-lg font-bold text-slate-900">Biometric Attendance System</h1>
                    <p class="mt-1 text-center text-sm text-slate-600">Staff &amp; faculty check-in / check-out</p>
                    <div class="my-6 border-t border-slate-200"></div>
                    {{ $slot }}
                </div>
            </div>

            </div>

            <footer class="mt-auto w-full border-t border-slate-800 bg-slate-900 px-4 py-6 text-center">
                <p class="text-xs text-slate-300">For authorised staff use only &middot; FAST NUCES - CFD Campus</p>
                <div class="text-center"><x-software-credit /></div>
            </footer>
        </div>
    </body>
</html>
