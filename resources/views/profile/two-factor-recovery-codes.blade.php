{{--
    Recovery codes page (Haroon, 2026-12-06 — A1, TOTP).

    8 one-time codes — SIRF generation/regenerate ke foran baad
    session flash se dikhte hain, EK dafa. Refresh ya dobara kholne
    par yahan nahi aate (controller redirect kar deta hai) — is liye
    inhe abhi save karna hai. Har code ek dafa chalta hai; istemal
    par hash list se delete ho jata hai.

    Yeh page codes DOBARA nahi dikhata — kho jayein to sirf
    "Regenerate" se naye bante hain (purane sab khatam).
--}}
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-800 leading-tight">
            {{ __('Recovery Codes') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                @if (session('success'))
                    <p class="mb-4 text-sm font-medium text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-4 py-3">{{ session('success') }}</p>
                @endif
                <p class="text-sm font-medium text-slate-700">Save these recovery codes somewhere safe — each works once, and they are shown only this one time. If you lose your phone, these are the only way back in.</p>
                <ul class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    @foreach($codes as $code)
                        <li class="font-mono text-base font-semibold tracking-wider text-slate-900 bg-slate-50 border border-slate-200 rounded-lg px-4 py-2">{{ $code }}</li>
                    @endforeach
                </ul>
                <a href="{{ route('profile.two-factor.show') }}" class="mt-6 inline-flex items-center rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-800">Done — back to two-factor settings</a>
            </div>
        </div>
    </div>
</x-app-layout>
