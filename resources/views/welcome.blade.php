<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Attendance | FAST NUCES CFD</title>
        <link rel="icon" type="image/png" href="{{ asset('images/fast-nuces-logo.png') }}">
        {{-- Master Report 8 P1-15 (same as layouts/app): NO file_exists
             guard around @vite any more. The guard served the page
             unstyled (and silently broken) instead of telling anyone
             the build was missing. A missing build now throws
             ViteManifestNotFoundException, which bootstrap/app.php
             renders as the friendly 503 build-missing page. --}}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-slate-100 text-slate-900">
        <div class="relative min-h-screen flex flex-col items-center justify-center px-4 py-12">
            <div class="absolute inset-x-0 top-0 h-1 bg-sky-700" aria-hidden="true"></div>
            <img src="{{ asset('images/fast-nuces-logo.png') }}" alt="FAST NUCES logo" width="80" height="80" class="h-20 w-20 object-contain">
            <p class="mt-4 text-xl font-extrabold tracking-tight text-slate-900">FAST NUCES</p>
            <p class="mt-1 text-sm text-slate-600">National University of Computer and Emerging Sciences</p>
            <span class="mt-3 inline-flex items-center rounded-full bg-sky-50 px-3 py-1 text-xs font-semibold text-sky-700 ring-1 ring-inset ring-sky-200">Chiniot-Faisalabad Campus (CFD)</span>

            <h1 class="mt-8 text-3xl font-bold tracking-tight text-slate-900 text-center">Biometric Attendance</h1>
            <p class="mt-2 text-base text-slate-600 text-center max-w-md">Live biometric check-in &amp; check-out for staff and faculty — Computing Labs, CFD Campus.</p>

            <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                @auth
                    <a href="{{ url('/dashboard') }}" class="inline-flex items-center rounded-lg bg-sky-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Go to Dashboard</a>
                @else
                    <a href="{{ route('login') }}" class="inline-flex items-center rounded-lg bg-sky-700 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500">Log in</a>
                @endauth
            </div>

            <p class="mt-10 text-center text-xs text-slate-600">For authorised staff use only &middot; FAST NUCES &mdash; CFD Campus &middot; <a href="https://cfd.nu.edu.pk/" target="_blank" rel="noopener" class="font-medium text-sky-700 hover:text-sky-800">cfd.nu.edu.pk</a></p>
        </div>
    </body>
</html>
