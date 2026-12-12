{{-- Primary button (UX review 2026-12-12, items 9/10): min-h-11
     touch target aur py-2.5, focus ring sky-600. Yeh class string
     CANONICAL hai: jahan raw button ya link primary look mein ho
     (link component nahi ban sakta, link hi rahega), wahi string
     copy hogi, naya variant nahi banega.
     What it is for: page ka main action (Save, Filter, Add).
     What it is NOT for: Approve (emerald wala alag hai), Reject ya
     Delete (danger outline hai), aur Cancel (secondary hai). --}}
<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex min-h-11 items-center justify-center rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-sky-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50']) }}>{{ $slot }}</button>
