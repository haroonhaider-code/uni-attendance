@props([
    'name',
    'show' => false,
    'maxWidth' => '2xl'
])

@php
$maxWidth = [
    'sm' => 'sm:max-w-sm',
    'md' => 'sm:max-w-md',
    'lg' => 'sm:max-w-lg',
    'xl' => 'sm:max-w-xl',
    '2xl' => 'sm:max-w-2xl',
][$maxWidth];
@endphp

{{-- Modal (UX review should-fix 18, 2026-12-12): panel par
     role=dialog + aria-modal + aria-labelledby hai, taake screen
     reader isay dialog samjhe, aam div NAHI. Heading ko id
     "modal-title-{name}" dena lazmi hai, warna labelledby khaali
     rahega. Band honay par focus wapas usi button par jata hai
     jis ne khola tha - pehle focus body par gir jata tha aur
     keyboard wala user kho jata tha. --}}
<div
    x-data="modal(@js($show), {{ $attributes->has('focusable') ? 'true' : 'false' }})"
    x-on:open-modal.window="$event.detail == '{{ $name }}' ? show = true : null"
    x-on:close-modal.window="$event.detail == '{{ $name }}' ? show = false : null"
    x-on:close.stop="show = false"
    x-on:keydown.escape.window="show = false"
    x-on:keydown.tab.prevent="onTab"
    x-on:keydown.shift.tab.prevent="onShiftTab"
    x-show="show"
    class="fixed inset-0 overflow-y-auto px-4 py-6 sm:px-0 z-50"
    style="display: {{ $show ? 'block' : 'none' }};"
>
    <div
        x-show="show"
        class="fixed inset-0 transform transition-all"
        x-on:click="show = false"
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-200"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
    >
        <div class="absolute inset-0 bg-slate-900 opacity-75"></div>
    </div>

    <div
        x-show="show"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modal-title-{{ $name }}"
        class="mb-6 bg-white rounded-xl overflow-hidden shadow-xl ring-1 ring-slate-200 transform transition-all sm:w-full {{ $maxWidth }} sm:mx-auto"
        x-transition:enter="ease-out duration-300"
        x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave="ease-in duration-200"
        x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
    >
        {{ $slot }}
    </div>
</div>
