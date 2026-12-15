{{-- Saanjha footer (Haroon, 2026-12-15): pehle wala footer sirf
     ek kaali patti thi, beech mein chhota sa text, koi brand
     tartib NAHI thi; Haroon ne kaha footer kharab kar diya hai.
     Ab footer ek mukammal university product jaisa hai: upar
     sky accent line, left par logo ke saath brand lockup, right
     par authorised note aur campus link, neeche divider ke
     saath copyright aur developer credit. App, guest aur
     welcome teeno yahi component istemal karte hain taake footer
     har jagah ek jaisa rahe. Header ka rang NAHI badla, scheme
     wohi sky/slate hai. Naya link ya jhoota dawa yahan NAHI
     lagana, sirf asal campus link hai. --}}
<footer class="relative mt-auto bg-slate-900 text-slate-300">
    <div class="h-1 bg-gradient-to-r from-sky-800 via-sky-500 to-sky-800" aria-hidden="true"></div>
    <div class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="flex flex-col gap-6 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center gap-3.5">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-white p-1.5 shadow-sm ring-1 ring-white/20">
                    <img src="{{ asset('images/fast-nuces-logo.png') }}" alt="FAST NUCES logo" width="48" height="48" class="h-full w-full object-contain">
                </span>
                <div>
                    <p class="text-base font-bold tracking-tight text-white">FAST NUCES - CFD Campus</p>
                    <p class="mt-0.5 text-sm text-slate-300">Biometric Attendance System</p>
                </div>
            </div>
            <div class="flex flex-col items-start gap-2.5 md:items-end">
                <p class="text-sm font-medium text-white">For authorised staff use only</p>
                <a href="https://cfd.nu.edu.pk/" target="_blank" rel="noopener" class="inline-flex min-h-9 items-center rounded-full bg-slate-800 px-3.5 py-1.5 text-sm font-medium text-sky-300 ring-1 ring-inset ring-slate-700 transition hover:bg-slate-700/60 hover:text-sky-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300">cfd.nu.edu.pk</a>
            </div>
        </div>
        <div class="mt-7 flex flex-col gap-1.5 border-t border-slate-800 pt-5 text-xs text-slate-300 sm:flex-row sm:items-center sm:justify-between">
            <p>&copy; {{ date('Y') }} FAST NUCES - CFD Campus. All rights reserved.</p>
            <x-software-credit />
        </div>
    </div>
</footer>
