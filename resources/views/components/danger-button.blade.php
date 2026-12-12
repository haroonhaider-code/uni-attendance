{{-- Danger button, DESIGN-STANDARDS section 6: red TEXT / outline
     only, filled red button kabhi nahi. UX review 2026-12-12
     (items 9/10): min-h-11 touch target. Reject buttons bhi yahi
     canonical string use karte hain taake same action same lage.
     What it is for: Reject, Delete, Revoke jaisay nuqsan walay action.
     What it is NOT for: Approve (emerald hai) aur aam Cancel
     (secondary hai, red nahi). --}}
<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-red-700 shadow-sm ring-1 ring-inset ring-red-300 transition hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 disabled:cursor-not-allowed disabled:opacity-50']) }}>{{ $slot }}</button>
