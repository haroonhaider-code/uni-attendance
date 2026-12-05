{{-- Primary button, v11 button system (2026-12-05): text-sm semibold,
     normal case, rounded-lg — the same language as secondary-button,
     danger-button and the welcome-page CTA. The old Breeze default
     (text-xs, uppercase, tracking-widest) made every primary action
     in the app look smaller and shoutier than its neighbours. --}}
<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800 focus:bg-sky-800 active:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 focus-visible:ring-offset-2 transition ease-in-out duration-150 disabled:opacity-50']) }}>
    {{ $slot }}
</button>
