@props(['active'])

@php
// Master Report 8 (Team 3): the active state used to be
// Tailwind-only (bg-sky-50 + !text-sky-700 via the caller's class),
// which dies on a stale build — Haroon does not always run
// npm run build after pulling. The inline style below paints the
// active link blue even with stale compiled CSS, mirroring
// nav-link / responsive-nav-link (belt and braces: class AND style).
$style = ($active ?? false) ? 'color:#0369a1;background-color:#f0f9ff;' : '';
@endphp

<a {{ $attributes->merge(['class' => 'block w-full px-4 py-2 text-start text-sm leading-5 text-slate-700 hover:bg-slate-100 focus:outline-none focus:bg-slate-100 transition duration-150 ease-in-out']) }} @if($style) style="{{ $style }}" 
@endif>{{ $slot }}</a>
