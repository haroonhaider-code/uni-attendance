{{--
    Two-factor settings page (Haroon, 2026-12-06 — A1, TOTP).

    Do haalatein: enrolment (QR scan + 6-digit code se confirm) aur
    enabled (recovery codes ki ginti, regenerate, disable — disable
    ke liye current password lazmi hai).

    QR + manual secret SIRF enrolment mein dikhte hain — confirm
    hone ke baad dobara nahi (secret phir kabhi screen par nahi
    aata). Mandatory enforcement yahan NAHI hai — Haroon ke enroll
    karne ke baad alag step hai.
--}}
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-slate-800 leading-tight">
            {{ __('Two-Factor Authentication') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                @if (session('success'))
                    <p class="mb-4 text-sm font-medium text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-4 py-3">{{ session('success') }}</p>
                @endif
                @if ($errors->any())
                    <div class="mb-4 text-sm font-medium text-red-700 bg-red-50 border border-red-200 rounded-lg px-4 py-3">
                        <ul class="list-disc list-inside">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if($user->two_factor_confirmed_at)
                    {{-- Enabled state --}}
                    <p class="text-sm text-slate-600">Two-factor authentication is <span class="font-semibold text-emerald-700">enabled</span> since {{ $user->two_factor_confirmed_at->format('d M Y, h:i A') }}. Every login needs your authenticator app code (or a recovery code).</p>
                    <p class="mt-2 text-sm text-slate-600">Recovery codes left: <span class="font-semibold text-slate-900">{{ $recoveryCodesLeft }}</span> of 8. If you run out, regenerate new ones below (old ones stop working).</p>

                    <form method="POST" action="{{ route('profile.two-factor.recovery-codes.regenerate') }}" class="mt-4">
                        @csrf
                        <button type="submit" class="bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800">Regenerate recovery codes</button>
                    </form>

                    <form method="POST" action="{{ route('profile.two-factor.disable') }}" class="mt-6 border-t border-slate-200 pt-6">
                        @csrf
                        <div>
                            <label for="current_password" class="block text-sm font-medium text-slate-700">Your current password (to disable 2FA)</label>
                            <input type="password" id="current_password" name="current_password" required autocomplete="current-password" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm">
                        </div>
                        <button type="submit" class="mt-3 bg-red-600 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-red-700">Disable two-factor authentication</button>
                    </form>
                @else
                    {{-- Enrolment state --}}
                    <p class="text-sm text-slate-600">Scan this QR code with your authenticator app (Google Authenticator, Authy, Microsoft Authenticator), or enter the secret manually. Then type the 6-digit code to confirm.</p>

                    <div class="mt-4 flex flex-col items-start gap-4 sm:flex-row">
                        <div class="shrink-0 rounded-xl bg-white p-2 ring-1 ring-slate-200">
                            {{-- $qrCode data URI hai, raw SVG nahi, is liye img tag mein dikhate hain. Yeh sirf QR dikhane ke liye hai; enrolment ka flow is se nahi badalta. --}}
                            <img src="{{ $qrCode }}" alt="Two-factor authentication QR code" width="220" height="220">
                        </div>
                        <div class="text-sm">
                            <p class="font-medium text-slate-700">Manual entry secret</p>
                            <p class="mt-1 font-mono text-base font-semibold tracking-wider text-slate-900 break-all">{{ $secret }}</p>
                            <p class="mt-1 text-slate-600">Account: {{ $user->email }}</p>
                            <p class="mt-1 text-slate-600">Issuer: FAST NUCES CFD</p>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('profile.two-factor.confirm') }}" class="mt-6">
                        @csrf
                        <div>
                            <label for="code" class="block text-sm font-medium text-slate-700">6-digit code from your authenticator app</label>
                            <input type="text" id="code" name="code" required inputmode="numeric" autocomplete="one-time-code" maxlength="10" class="mt-1 block w-full border-slate-300 focus:border-sky-500 focus:ring-sky-500 rounded-md shadow-sm" placeholder="123456">
                        </div>
                        <button type="submit" class="mt-3 bg-sky-700 text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-sm hover:bg-sky-800">Confirm and enable</button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
