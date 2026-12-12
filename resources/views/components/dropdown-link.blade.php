@props(['active'])

@php
// Master Report 8 (Team 3): the active state used to be
// Tailwind-only (bg-sky-50 + !text-sky-700 via the caller's class),
// which dies on a stale build - Haroon does not always run
// npm run build after pulling. The inline style below paints the
// active link blue even with stale compiled CSS, mirroring
// nav-link / responsive-nav-link (belt and braces: class AND style).
$style = ($active ?? false) ? 'color:#0369a1;background-color:#f0f9ff;' : '';
@endphp

{{-- UX review should-fix 12 (2026-12-12): active link screen reader ko bhi batao, sirf rang se NAHI.
     Items 9/13: min-h-11 touch target aur focus par inset sky-600 ring,
     inset is liye ke panel ke kinare se ring katay nahi.
     What it is for: dropdown/mega-menu ke andar ke link.
     What it is NOT for: page ke aam link, un ka apna pattern hai. --}}
<a {{ $attributes->merge(['class' => 'flex min-h-11 w-full items-center px-4 py-2.5 text-start text-sm leading-5 text-slate-700 hover:bg-slate-100 focus:outline-none focus:bg-slate-100 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-sky-600 transition duration-150 ease-in-out']) }} @if($active ?? false) aria-current="page" @endif @if($style) style="{{ $style }}"
@endif>{{ $slot }}</a>
