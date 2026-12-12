{{-- Secondary button (UX review 2026-12-12, items 9/10/11):
     min-h-11 touch target, focus ring sky-600. Cancel har form par
     YAHI look hai, underline wala Cancel khatam. Raw link/button
     par bhi yahi canonical string copy hogi.
     What it is for: Cancel, Back type ke doosre darje ke action.
     What it is NOT for: main action (primary sky hai) aur Reject
     ya Delete (danger outline hai). --}}
<button {{ $attributes->merge(['type' => 'button', 'class' => 'inline-flex min-h-11 items-center justify-center rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm ring-1 ring-inset ring-slate-300 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 disabled:cursor-not-allowed disabled:opacity-50']) }}>{{ $slot }}</button>
