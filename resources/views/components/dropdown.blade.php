@props(['align' => 'right', 'width' => '48', 'contentClasses' => 'py-1 bg-white'])

@php
$alignmentClasses = match ($align) {
    'left' => 'ltr:origin-top-left rtl:origin-top-right start-0',
    'top' => 'origin-top',
    default => 'ltr:origin-top-right rtl:origin-top-left end-0',
};

$widthClasses = match ($width) {
    '48' => 'w-48',
    // 'mega', 'mega1', 'mega2', 'mega3' map to NO Tailwind class,
    // see $widthStyle below.
    'mega', 'mega1', 'mega2', 'mega3' => '',
    default => $width,
};

// Mega width (Haroon, 2026-12-07, More mega-menu): panel ki width
// INLINE style hai, Tailwind class nahi, jaan boojh kar. Haroon
// pull ke baad hamesha `npm run build` nahi chalata, is liye
// w-[560px] jaisi class stale CSS par ghaib ho jati aur panel
// content width par simat jata. Inline style width tab bhi paint
// karta hai (dropdown-link ke active style wala belt-and-braces
// rule). Shadow bhi inline hai, kyunke shadow-2xl compiled CSS
// mein nahi hai.
// Width column count se aati hai: mega1 280px (ek group), mega2
// 560px (do groups), mega3 720px (teen groups). 'mega' purana naam
// hai, mega2 jaisa hi.
// What it is for: More mega-menu ONLY.
// What it is NOT for: koi aur dropdown, profile/settings dropdown
// '48' (w-48, single column) rehta hai aur 'mega' pass nahi karta.
$widthStyle = match ($width) {
    'mega1' => 'width:280px;max-width:calc(100vw - 2rem);box-shadow:0 25px 50px -12px rgba(15,23,42,0.25);',
    'mega', 'mega2' => 'width:560px;max-width:calc(100vw - 2rem);box-shadow:0 25px 50px -12px rgba(15,23,42,0.25);',
    'mega3' => 'width:720px;max-width:calc(100vw - 2rem);box-shadow:0 25px 50px -12px rgba(15,23,42,0.25);',
    default => '',
};
@endphp

{{-- Master Report 7 (Team 3 P1-12): Escape closes the menu and
     returns focus to the trigger (keyboard users had no way to close
     it except clicking away, and focus was lost). The trigger is a
     button element in every caller, so x-ref="trigger" focuses it.
     UX review 2026-12-12 item 13: focus bahir jaye to panel band
     (@focusout), warna Tab se aage nikalne par mega-menu content ke
     upar khula rehta tha. Panel ki apni id hai aur trigger button
     par aria-controls usi id ko point karta hai.
     What it is for: keyboard se panel band karna aur screen reader
     ko trigger-panel rishta batana.
     What it is NOT for: panel ke andar focus ghoomne par band karna,
     is liye relatedTarget check hai, andar wala focus band nahi karta. --}}
@php $panelId = 'dropdown-panel-' . uniqid(); @endphp
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @close.stop="open = false" @focusout="if (! $el.contains($event.relatedTarget)) open = false" @keydown.escape.window="if (open) { open = false; $refs.trigger.querySelector('button, a')?.focus(); }">
    <div x-ref="trigger" @click="open = ! open" x-init="$el.querySelector('button, a')?.setAttribute('aria-controls', '{{ $panelId }}')">
        {{ $trigger }}
    </div>

    <div x-show="open" id="{{ $panelId }}"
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
