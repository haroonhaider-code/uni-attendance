<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Uni Attendance') }} | FAST NUCES CFD</title>
        <link rel="icon" type="image/png" href="{{ asset('images/fast-nuces-logo.png') }}">

        <!-- No external font CDN: this is an on-premise LAN system and
             must work fully offline. System font stack (tailwind font-sans). -->

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="min-h-screen bg-slate-100">
            @include('layouts.navigation')

            {{-- Global flash slot (Panel Round 3): every page shows session
                 status / success / error here. Per-page flash blocks were
                 removed from the individual views so a message is never
                 shown twice. Validation errors ($errors) still render
                 per-page, next to their forms. --}}
            @if (session('status') || session('success') || session('error'))
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6 space-y-3">
                    @if (session('status'))
                        <div class="bg-sky-50 border border-sky-200 text-sky-700 px-4 py-3 rounded-xl">
                            {{ session('status') }}
                        </div>
                    @endif

                    @if (session('success'))
                        <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl">
                            {{ session('success') }}
                        </div>
                    @endif

                    @if (session('error'))
                        <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl">
                            {{ session('error') }}
                        </div>
                    @endif
                </div>
            @endif

            <!-- Page Heading -->
            @isset($header)
                <header class="bg-white border-b border-slate-200">
                    <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <!-- Page Content -->
            <main>
                {{ $slot }}
            </main>

            <footer class="border-t border-slate-200 bg-white">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 text-center">
                    <p class="text-sm font-semibold text-slate-900">FAST NUCES | Chiniot-Faisalabad Campus</p>
                    <p class="mt-1 text-xs text-slate-500">&copy; {{ date('Y') }} FAST National University of Computer and Emerging Sciences (CFD Campus). All rights reserved.</p>
                    <p class="mt-1 text-xs text-slate-500">Uni Attendance System &middot; For authorised use only &middot; <a href="https://cfd.nu.edu.pk/" target="_blank" rel="noopener" class="font-medium text-sky-700 hover:text-sky-800">cfd.nu.edu.pk</a></p>
                </div>
            </footer>
        </div>
    </body>
</html>
