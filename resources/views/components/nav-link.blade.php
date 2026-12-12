@props(['active'])

@php
// URGENT re-check (Haroon, 2026-12-04 - "My Record blue nahi ho raha"):
// the old active state was ONLY a 2px sky underline - the link text
// stayed dark slate-900, exactly like an inactive link. On the live
// bar that underline sits on the bar's own bottom border and is easy
// to miss, so the link looked inactive even when :active was true.
// Active now turns the TEXT sky-700 as well (same as the mobile
// responsive-nav-link, which was already text-sky-700 + bg-sky-50),
// so "blue" is unmistakable.
$classes = ($active ?? false)
            ? 'inline-flex items-center px-1 pt-1 border-b-2 border-sky-500 text-sm font-medium leading-5 text-sky-700 whitespace-nowrap shrink-0 focus:outline-none focus:border-sky-600 transition duration-150 ease-in-out'
            : 'inline-flex items-center px-1 pt-1 border-b-2 border-transparent text-sm font-medium leading-5 text-slate-600 whitespace-nowrap shrink-0 hover:text-slate-700 hover:border-slate-300 focus:outline-none focus:text-slate-700 focus:border-slate-300 transition duration-150 ease-in-out';
// ROBUST fix (Haroon, 2026-12-04 - blue STILL missing live, 3rd
// report): the blue above depends on Tailwind classes being in the
// compiled CSS, which only happens if Haroon runs "npm run build"
// after pulling - and he does not always do that. The inline style
// below does NOT need any build: it paints the link blue even with a
// stale compiled CSS. Belt and braces - class AND style.
$style = ($active ?? false) ? 'color:#0369a1;border-bottom-color:#0ea5e9;' : '';
@endphp

{{-- UX review should-fix 12 (2026-12-12): active link screen reader ko bhi batao, sirf rang se NAHI. --}}
<a {{ $attributes->merge(['class' => $classes]) }} @if($active ?? false) aria-current="page" @endif @if($style) style="{{ $style }}"
@endif>
    {{ $slot }}
</a>
