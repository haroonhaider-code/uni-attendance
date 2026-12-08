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
            <main>
                {{ $slot }}
            </main>

            <footer class="border-t border-slate-200 bg-white">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 text-center">
                    <p class="text-sm font-semibold text-slate-900">FAST NUCES | Chiniot-Faisalabad Campus</p>
                    <p class="mt-1 text-xs text-slate-600">&copy; {{ date('Y') }} FAST National University of Computer and Emerging Sciences (CFD Campus). All rights reserved.</p>
                    <p class="mt-1 text-xs text-slate-600">Biometric Attendance System &middot; For authorised use only &middot; <a href="https://cfd.nu.edu.pk/" target="_blank" rel="noopener" class="font-medium text-sky-700 hover:text-sky-800">cfd.nu.edu.pk</a></p>
                    <x-software-credit />
                </div>
            </footer>
        </div>

        <script nonce="{{ $cspNonce ?? '' }}">
            // Double-submit rokna (security audit Q2, 2026-12-08):
            // form submit hote hi uska submit button band kar do,
            // taake doosri click se wohi request dobara na jaye. Yeh
            // delete wale confirm dialog ko NAHI todta (cancel par
            // submit event chalta hi nahi) aur JS se form.submit()
            // par bhi NAHI chalta (programmatic submit par submit
            // event fire nahi hota). Yeh sirf pehli parat hai -
            // server wali hifazat (transaction + lock + unique
            // index) is ki jagah NAHI hai, us ke baghair yeh kafi
            // nahi hota.
            document.addEventListener('submit', function (e) {
                var button = e.target.querySelector('[type=submit]');
                if (button) {
                    button.disabled = true;
                }
            });
        </script>
    </body>
</html>
