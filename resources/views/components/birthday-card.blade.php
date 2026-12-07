{{--
    birthday-card component, Haroon, 2026-12-07: dashboard "Happy Birthday"
    card. Shows ONLY the logged-in person's own birthday (never anyone
    else's, no list, no email, no upcoming birthdays).
    Props: employee (Employee or null). Renders nothing when null.
    Balloons (Haroon, 2026-12-07 14:58): a few small inline-SVG balloons
    with a gentle float, inside this card only, never anywhere else on
    the dashboard. The design system bans animations generally; this
    gentle float is Haroon-approved for this card only. pointer-events
    none + overflow hidden, so balloons never cover content or block
    any button. Respects prefers-reduced-motion.
--}}
@props(['employee' => null])

@if($employee)
    <section aria-label="Happy birthday" class="relative overflow-hidden rounded-xl border border-slate-200 bg-white px-6 py-5 shadow-sm">
        <style>
            @keyframes birthday-float { from { transform: translateY(0); } to { transform: translateY(-7px); } }
            .birthday-balloon { animation: birthday-float 3s ease-in-out infinite alternate; }
            @media (prefers-reduced-motion: reduce) { .birthday-balloon { animation: none; } }
        </style>
        <div class="birthday-balloons pointer-events-none absolute right-5 top-1/2 flex -translate-y-1/2 items-end gap-1.5" aria-hidden="true">
            <svg class="birthday-balloon h-8 w-6 text-sky-600" style="animation-duration:3.2s" viewBox="0 0 24 36" fill="currentColor">
                <ellipse cx="12" cy="11" rx="9" ry="10" />
                <path d="M10 21 L14 21 L12 25 Z" />
                <path d="M12 25 C 10 29, 14 31, 12 35" fill="none" stroke="currentColor" stroke-width="1" />
            </svg>
            <svg class="birthday-balloon h-11 w-8 text-emerald-600" style="animation-duration:3.8s; animation-delay:.5s" viewBox="0 0 24 36" fill="currentColor">
                <ellipse cx="12" cy="11" rx="9" ry="10" />
                <path d="M10 21 L14 21 L12 25 Z" />
                <path d="M12 25 C 10 29, 14 31, 12 35" fill="none" stroke="currentColor" stroke-width="1" />
            </svg>
            <svg class="birthday-balloon h-7 w-5 text-amber-600" style="animation-duration:2.8s; animation-delay:.9s" viewBox="0 0 24 36" fill="currentColor">
                <ellipse cx="12" cy="11" rx="9" ry="10" />
                <path d="M10 21 L14 21 L12 25 Z" />
                <path d="M12 25 C 10 29, 14 31, 12 35" fill="none" stroke="currentColor" stroke-width="1" />
            </svg>
        </div>
        <div class="flex items-center gap-4 pr-24">
            <x-profile-photo :photo="$employee->photoUrl()" :name="$employee->name" size="h-12 w-12" />
            <div>
                <h2 class="text-lg font-semibold text-slate-900">Happy Birthday, {{ $employee->name }}!</h2>
                <p class="mt-1 text-sm text-slate-600">Have a wonderful day!</p>
            </div>
        </div>
    </section>
@endif
