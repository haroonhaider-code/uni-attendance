{{-- Destructive action, DESIGN-STANDARDS §6: red TEXT / outline only — never a filled red button. --}}
<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-red-600 shadow-sm ring-1 ring-inset ring-red-300 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 disabled:opacity-25']) }}>
    {{ $slot }}
</button>
