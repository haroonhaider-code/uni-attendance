@props(['align' => 'right', 'width' => '48', 'contentClasses' => 'py-1 bg-white'])

@php
$alignmentClasses = match ($align) {
    'left' => 'ltr:origin-top-left rtl:origin-top-right start-0',
    'top' => 'origin-top',
    default => 'ltr:origin-top-right rtl:origin-top-left end-0',
};

$widthClasses = match ($width) {
    '48' => 'w-48',
    // 'mega' maps to NO Tailwind class — see $widthStyle below.
    'mega' => '',
    default => $width,
};

// Mega width (Haroon, 2026-12-07 — More mega-menu): the panel width
// is an INLINE style, not a Tailwind class, on purpose. Haroon does
// not always run `npm run build` after pulling, so a w-[560px] class
// would silently vanish on stale compiled CSS and the panel would
// collapse to content width. The inline style paints the width even
// then (same belt-and-braces rule as dropdown-link's active style).
// What it is for: the More mega-menu ONLY — a 560px two-column panel
// that never runs past the viewport edge (max-width caps it).
// What it is NOT for: any other dropdown — the profile/settings
// dropdown stays '48' (w-48, single column) and must not pass 'mega'.
$widthStyle = $width === 'mega' ? 'width:560px;max-width:calc(100vw - 2rem);' : '';
@endphp

{{-- Master Report 7 (Team 3 P1-12): Escape closes the menu and
     returns focus to the trigger (keyboard users had no way to close
     it except clicking away, and focus was lost). The trigger is a
     button element in every caller, so x-ref="trigger" focuses it. --}}
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @close.stop="open = false" @keydown.escape.window="if (open) { open = false; $refs.trigger.querySelector('button, a')?.focus(); }">
    <div x-ref="trigger" @click="open = ! open">
        {{ $trigger }}
    </div>

    <div x-show="open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            x-transition:leave="transition ease-in duration-75"
            x-transition:leave-start="opacity-100 scale-100"
            x-transition:leave-end="opacity-0 scale-95"
            class="absolute z-50 mt-2 {{ $widthClasses }} rounded-xl shadow-xl {{ $alignmentClasses }}"
            style="display: none;{{ $widthStyle }}"
            @click="open = false">
        <div class="rounded-xl ring-1 ring-slate-200 {{ $contentClasses }}">
            {{ $content }}
        </div>
    </div>
</div>
