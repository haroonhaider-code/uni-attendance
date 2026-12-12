@props(['active'])

@php
$classes = ($active ?? false)
            ? 'flex min-h-11 w-full items-center ps-3 pe-4 py-3 border-l-4 border-sky-500 text-start text-base font-medium text-sky-700 bg-sky-50 focus:outline-none focus:text-sky-800 focus:bg-sky-100 focus:border-sky-600 transition duration-150 ease-in-out'
            : 'flex min-h-11 w-full items-center ps-3 pe-4 py-3 border-l-4 border-transparent text-start text-base font-medium text-slate-600 hover:text-slate-800 hover:bg-slate-50 hover:border-slate-300 focus:outline-none focus:text-slate-800 focus:bg-slate-50 focus:border-slate-300 transition duration-150 ease-in-out';
// ROBUST fix (Haroon, 2026-12-04 - blue STILL missing live, 3rd
// report): same as nav-link - the inline style paints the active
// link blue even when the compiled CSS is stale because "npm run
// build" was not run after pulling. Class AND style, belt and braces.
$style = ($active ?? false) ? 'color:#0369a1;background-color:#f0f9ff;border-left-color:#0ea5e9;' : '';
@endphp

{{-- UX review should-fix 12 (2026-12-12): active link screen reader ko bhi batao, sirf rang se NAHI. --}}
<a {{ $attributes->merge(['class' => $classes]) }} @if($active ?? false) aria-current="page" @endif @if($style) style="{{ $style }}"
@endif>
    {{ $slot }}
</a>
