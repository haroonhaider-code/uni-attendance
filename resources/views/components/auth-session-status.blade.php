@props(['status'])

@if ($status)
    {{-- Round 5 (Panel Round 4, P5 #4): never print a raw slug on an auth
         page. Known slugs map to friendly text; a full sentence passes
         through unchanged; any other slug-like value falls back to a
         generic message instead of showing the raw slug.
         v11 (2026-12-05): the status is now a boxed, ringed notice
         (emerald-50 + ring) instead of bare green text — it matches
         the app-layout flash treatment and stays visible on the
         white guest card. --}}
    @php
        $statusMessages = [
            'profile-updated' => 'Profile updated.',
            'password-updated' => 'Password updated.',
            'verification-link-sent' => 'Verification link sent — please check your email.',
        ];
        $statusText = $statusMessages[$status] ?? (str_contains($status, ' ') ? $status : 'Saved.');
    @endphp
    <div {{ $attributes->merge(['class' => 'flex items-start gap-2 rounded-lg bg-emerald-50 px-3 py-2 font-medium text-sm text-emerald-700 ring-1 ring-inset ring-emerald-200']) }}>
        <svg class="mt-0.5 h-4 w-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
        <span>{{ $statusText }}</span>
    </div>
@endif
