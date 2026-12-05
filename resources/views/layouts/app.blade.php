<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Attendance | FAST NUCES CFD</title>
        <link rel="icon" type="image/png" href="{{ asset('images/fast-nuces-logo.png') }}">

                <!-- Koi external font CDN nahi: ye on-premise LAN system hai aur poori tarah
            offline chalna chahiye. System font stack (tailwind font-sans) hi use hota hai. -->

        <!-- Scripts -->
                {{-- @vite ke around file_exists guard AB NAHI hai. Pehle
            guard page ko bina style ke (bina CSS, bina
            Alpine) khamoshi se kharab dikhata tha, bajaye ye batane
            ke ke build missing hai. Ab missing build par
            ViteManifestNotFoundException aata hai, jise bootstrap/app.php friendly 503 build-missing page
            ke tor par dikhata hai (stale public/hot file ke
            liye bhi waisa hi). --}}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="min-h-screen bg-slate-100">
            @include('layouts.navigation')

                        {{-- Global flash messages: success/status yahan EK dafa rehte hain,
                har page ke liye. Punches/shifts/leaves index views se duplicate
                success slots hata diye gaye the. Form errors apne
                page par rehte hain (field context). --}}
            @if (session('success'))
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                    <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl" role="status">{{ session('success') }}</div>
                </div>
            @endif
                        {{-- Teeno profile slugs aam messages NAHI hain — un ko
                verbatim print karne se har profile save ke baad raw
                slug ("profile-updated" waghera) dikhta tha. Is liye yahan un ko
                friendly text se map kiya gaya hai. --}}
            @if (session('status'))
                @php
                    $statusMessages = [
                        'profile-updated' => 'Profile updated.',
                        'profile-photo-updated' => 'Profile photo updated.',
                        'profile-photo-removed' => 'Profile photo removed.',
                        'password-updated' => 'Password updated.',
                        'verification-link-sent' => 'Verification link sent — please check your email.',
                    ];
                    // Agar slug unknown ho to generic
                    // message dikhta hai — user ko
                    // raw slug kabhi nahi dikhana.
                    $statusText = $statusMessages[session('status')] ?? 'Saved.';
                @endphp
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                    <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl" role="status">{{ $statusText }}</div>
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
                    <p class="mt-1 text-xs text-slate-600">&copy; {{ date('Y') }} FAST National University of Computer and Emerging Sciences (CFD Campus). All rights reserved.</p>
                    <p class="mt-1 text-xs text-slate-600">Biometric Attendance System &middot; For authorised use only &middot; <a href="https://cfd.nu.edu.pk/" target="_blank" rel="noopener" class="font-medium text-sky-700 hover:text-sky-700">cfd.nu.edu.pk</a></p>
                </div>
            </footer>
        </div>
    </body>
</html>
