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
             silently broken - no CSS, no Alpine) instead of telling
             anyone the build was missing. A missing build now throws
             ViteManifestNotFoundException, which bootstrap/app.php
             renders as the friendly 503 build-missing page (and the
             same for a stale public/hot file). --}}
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        {{-- Skip link (UX review should-fix 12, 2026-12-12): keyboard
             wala user har page par poori nav tab kiye baghair seedha
             asal content par jaye. Aam halat mein chhupa rehta hai,
             sirf focus par dikhta hai - mouse walon ke liye NAHI hai,
             aur nav hatata bhi NAHI hai. --}}
        <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-sky-700 focus:shadow-lg focus:outline-none focus:ring-2 focus:ring-sky-600">Skip to main content</a>
        <div class="min-h-screen bg-slate-100">
            @include('layouts.navigation')

            {{-- Global flash messages (Senior v5): success/status live here
                 once, for every page. Per-page duplicate success slots
                 were removed from punches/shifts/leaves index views.
                 Form errors stay on their own page (field context).
                 UX review must-fix 2 (2026-12-12): aakhri 6 pages ke
                 duplicate success block bhi hataye, aur session error
                 ke liye yahin ek global role=alert jagah jodi - pehle
                 sirf 2 pages error dikhate thay, baaki par error
                 khamoshi se ghayab ho jata tha. Yeh field wali
                 validation errors ki jagah NAHI hai, woh apni page
                 par hi rehti hain. --}}
            @if (session('error'))
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl" role="alert">{{ session('error') }}</div>
                </div>
            @endif
            @if (session('success'))
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                    <div class="flex items-start gap-2 bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl" role="status"><svg class="mt-0.5 h-4 w-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg><span>{{ session('success') }}</span></div>
                </div>
            @endif
            {{-- Photo skip list (Haroon, 2026-12-07): which employees
                 ended up without a photo, ID + name, capped at 20. --}}
            @if (session('photo_skipped'))
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl" role="status">
                        <p class="font-semibold text-sm">No photo for:</p>
                        <ul class="mt-1 text-sm list-disc list-inside">
                            @foreach (array_slice(session('photo_skipped'), 0, 20) as $skippedPhoto)
                                <li>{{ $skippedPhoto['employee_id'] }}@if (! empty($skippedPhoto['name'])) ({{ $skippedPhoto['name'] }})@endif</li>
                            @endforeach
                        </ul>
                        @if (count(session('photo_skipped')) > 20)
                            <p class="mt-1 text-sm">+{{ count(session('photo_skipped')) - 20 }} more</p>
                        @endif
                    </div>
                </div>
            @endif
            {{-- Import skip list (Haroon, 2026-12-07): which rows were
                 skipped and why, ID + name + reason, capped at 20. --}}
            @if (session('import_skipped'))
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
                    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl" role="status">
                        <p class="font-semibold text-sm">Skipped:</p>
                        <ul class="mt-1 text-sm list-disc list-inside">
                            @foreach (array_slice(session('import_skipped'), 0, 20) as $skippedRow)
                                <li>{{ $skippedRow['employee_id'] }}@if (! empty($skippedRow['name'])) ({{ $skippedRow['name'] }})@endif: {{ $skippedRow['reason'] }}</li>
                            @endforeach
                        </ul>
                        @if (count(session('import_skipped')) > 20)
                            <p class="mt-1 text-sm">+{{ count(session('import_skipped')) - 20 }} more</p>
                        @endif
                    </div>
                </div>
            @endif
            {{-- Round 4 P0 #14: the three profile slugs are NOT generic
                 messages - printing them verbatim showed raw slugs
                 ("profile-updated" etc.) after every profile save.
                 They are mapped to friendly text here instead. --}}
            @if (session('status'))
                @php
                    $statusMessages = [
                        'profile-updated' => 'Profile updated.',
                        'profile-photo-updated' => 'Profile photo updated.',
                        'profile-photo-removed' => 'Profile photo removed.',
                        'password-updated' => 'Password updated.',
                        'verification-link-sent' => 'Verification link sent - please check your email.',
                    ];
                    // Round 5 (Panel Round 4, P5 #5): an unknown slug
                    // falls back to a generic message - never print the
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
            {{-- id skip link ke liye hai (should-fix 12); tabindex -1
                 se focus yahan aa sakta hai, tab order NAHI badalta. --}}
            <main id="main-content" tabindex="-1">
                {{ $slot }}
            </main>

            {{-- Dark navy footer (Haroon ne 2026-12-07 ko manzoor kiya
                 tha, lagaya UX review should-fix 25 par 2026-12-12):
                 bg slate-900, safed title, slate-300 baaki text,
                 sky-300 link - yeh jodiyan dark par contrast pass
                 karti hain. Purane slate-600 / sky-700 yahan NAHI
                 chalenge, dark par fail ho jate hain. Upar wali
                 header patti ka rang NAHI badla. Guest aur welcome
                 footer bhi yahi rang hai. --}}
            <footer class="border-t border-slate-800 bg-slate-900">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 text-center">
                    <p class="text-sm font-semibold text-white">FAST NUCES | Chiniot-Faisalabad Campus</p>
                    <p class="mt-1 text-xs text-slate-300">&copy; {{ date('Y') }} FAST National University of Computer and Emerging Sciences (CFD Campus). All rights reserved.</p>
                    <p class="mt-1 text-xs text-slate-300">Biometric Attendance System &middot; For authorised use only &middot; <a href="https://cfd.nu.edu.pk/" target="_blank" rel="noopener" class="inline-flex min-h-6 items-center py-0.5 font-medium text-sky-300 hover:text-sky-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300 rounded">cfd.nu.edu.pk</a></p>
                    <x-software-credit />
                </div>
            </footer>
        </div>

        {{-- Note (UX review must-fix 1, 2026-12-12): yahan pehle ek
             inline script submit par button band karti thi. Woh
             confirm wale handler se PEHLE chalti thi, is liye confirm
             cancel karne par button hamesha ke liye band reh jata
             tha. Ab ek hi handler resources/js/app.js mein hai:
             pehle confirm, phir buttons band. Inline script yahan
             dobara NAHI lagani. --}}
    </body>
</html>
