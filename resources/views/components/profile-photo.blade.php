{{--
    profile-photo component - one avatar everywhere a person appears.
    Props: photo (public URL or null), name (for alt text + initials
    fallback), size (Tailwind h/w classes, default h-9 w-9).
    Shows the uploaded photo when one exists, otherwise the same
    initials circle as before - no page needs its own fallback logic.
--}}
@props(['photo' => null, 'name' => '', 'size' => 'h-9 w-9'])

@php
    // Graphic v11 (2026-12-05): initials text scales with the avatar size -
    // v10 mapped only h-28 and h-10, so the h-20 profile-page avatar got
    // text-xs initials lost inside an 80px circle. Every size used in
    // the app now has its own step (h-20 = the profile page).
    $initialsSize = str_contains($size, 'h-28') ? 'text-3xl' : (str_contains($size, 'h-20') ? 'text-xl' : (str_contains($size, 'h-10') ? 'text-sm' : 'text-xs'));
    $initials = collect(preg_split('/\s+/', trim($name)))
        ->filter()
        ->take(2)
        ->map(fn ($part) => strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
@endphp

@if($photo)
    <img src="{{ $photo }}" alt="{{ $name }}'s photo" class="{{ $size }} shrink-0 rounded-full object-cover ring-1 ring-slate-200">
@else
    <span class="inline-flex {{ $size }} shrink-0 items-center justify-center rounded-full bg-sky-50 {{ $initialsSize }} font-bold text-sky-700 ring-1 ring-inset ring-slate-200">{{ $initials ?: '?' }}</span>
@endif
