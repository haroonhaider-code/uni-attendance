<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @php
            // B32: prefix the tab title with the page name so open tabs are
            // distinguishable. Derived from the route name (first segment,
            // humanised); falls back to the first URL segment; no prefix
            // when neither is available.
            $routeName = request()->route()?->getName();
            $pageName = $routeName
                ? ucwords(str_replace(['.', '-', '_'], ' ', explode('.', $routeName)[0]))
                : (request()->segment(1) ? ucwords(str_replace(['-', '_'], ' ', request()->segment(1))) : null);
        @endphp
        <title>{{ $pageName ? $pageName.' | ' : '' }}Attendance | FAST NUCES CFD</title>
        <link rel="icon" type="image/png" href="{{ asset('images/fast-nuces-logo.png') }}">

        <!-- No external font CDN: this is an on-premise LAN system and
             must work fully offline. System font stack (tailwind font-sans). -->

        <!-- Scripts -->
        {{-- Master Report 8 P1-15: NO file_exists guard around @vite
             any more. The guard served the page unstyled (and
             silently broken. No CSS, no Alpine) instead of telling
             anyone the build was missing. A missing build now throws
             ViteManifestNotFoundException, which bootstrap/app.php
             renders as the friendly 503 build-missing page (and the
             same for a stale public/hot file). --}}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="min-h-screen bg-slate-100">
            @include('layouts.navigation')

            {{-- Global flash messages (Senior v5): success/status live here
                 once, for every page. Per-page duplicate success slots
                 were removed from punches/shifts/leaves index views.
                 Form errors stay on their own page (field context). --}}
            @if (session('success'))
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                    <div class="flex items-start gap-2 bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl" role="status"><svg class="mt-0.5 h-4 w-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg><span>{{ session('success') }}</span></div>
                </div>
            @endif
            {{-- Round 4 P0 #14: the three profile slugs are NOT generic
                 messages. Printing them verbatim showed raw slugs
                 ("profile-updated" etc.) after every profile save.
                 They are mapped to friendly text here instead. --}}
            @if (session('status'))
                @php
                    $statusMessages = [
                        'profile-updated' => 'Profile updated.',
                        'profile-photo-updated' => 'Profile photo updated.',
                        'profile-photo-removed' => 'Profile photo removed.',
                        'password-updated' => 'Password updated.',
                        'verification-link-sent' => 'Verification link sent. Please check your email.',
                    ];
                    // Round 5 (Panel Round 4, P5 #5): an unknown slug
                    // falls back to a generic message. Never print the
                    // raw slug to the user.
                    $statusText = $statusMessages[session('status')] ?? 'Saved.';
                @endphp
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                    <div class="flex items-start gap-2 bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl" role="status"><svg class="mt-0.5 h-4 w-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg><span>{{ $statusText }}</span></div>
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

            {{-- Footer: dark navy with white text (FAST branding). Colours are inline so the footer keeps its look even on a stale CSS build. --}}
            <footer style="background:#0B2A5B;border-top:1px solid #0B2A5B;">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 text-center" style="color:#CBD5E1;">
                    <p class="text-sm font-semibold" style="color:#FFFFFF;">FAST NUCES | Chiniot-Faisalabad Campus</p>
                    <p class="mt-1 text-xs" style="color:#CBD5E1;">&copy; {{ date('Y') }} FAST National University of Computer and Emerging Sciences (CFD Campus). All rights reserved.</p>
                    <p class="mt-1 text-xs" style="color:#CBD5E1;">Biometric Attendance System &middot; For authorised use only &middot; <a href="https://cfd.nu.edu.pk/" target="_blank" rel="noopener" class="font-medium" style="color:#7DD3FC;">cfd.nu.edu.pk</a></p>
                    <x-software-credit />
                </div>
            </footer>
        </div>
    </body>
</html>
