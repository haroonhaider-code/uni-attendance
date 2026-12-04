@props(['status'])

@if ($status)
    {{-- Round 5 (Panel Round 4, P5 #4): never print a raw slug on an auth
         page. Known slugs map to friendly text; a full sentence passes
         through unchanged; any other slug-like value falls back to a
         generic message instead of showing the raw slug. --}}
    @php
        $statusMessages = [
            'profile-updated' => 'Profile updated.',
            'password-updated' => 'Password updated.',
            'verification-link-sent' => 'Verification link sent — please check your email.',
        ];
        $statusText = $statusMessages[$status] ?? (str_contains($status, ' ') ? $status : 'Saved.');
    @endphp
    <div {{ $attributes->merge(['class' => 'font-medium text-sm text-emerald-700']) }}>
        {{ $statusText }}
    </div>
@endif
