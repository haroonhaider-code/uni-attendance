<x-app-layout>
    <x-slot name="header">
        <a href="{{ route('dashboard') }}" class="inline-flex min-h-11 items-center px-1 -mx-1 text-sm text-slate-600 underline focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-600 rounded-lg">&larr; Back to Dashboard</a>
        <p class="mt-2 text-xs font-semibold uppercase tracking-widest text-[#16498C]" style="color:#16498C">FAST NUCES &middot; Chiniot&ndash;Faisalabad Campus</p>
        <h1 class="mt-1 text-2xl font-semibold text-slate-900 leading-tight">
            {{ __('Email Settings') }}
        </h1>
        <p class="mt-1 text-sm text-slate-600">Sending starts once the mailbox is chosen. MAIL_* goes in the server .env (IT admin).</p>
    </x-slot>

    <div class="py-6 sm:py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Honest status: never claim sending works while it does not. --}}
            @if ($sendingEnabled)
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700" role="status">
                    Email sending is ON - mailer is <strong>{{ $mailer }}</strong>.
                </div>
            @else
                <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700" role="status">
                    <strong>Email sending is OFF</strong> - current mailer is <strong>{{ $mailer }}</strong>. No email is sent yet.
                    In-app notifications still work.
                </div>
            @endif

            {{-- Live config (read-only): what the server actually uses today. --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <h3 class="text-lg font-semibold text-slate-900">Current live settings</h3>
                <p class="mt-1 text-sm text-slate-600">From the server config. Change them in the server <code>.env</code> file.</p>
                <dl class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Mailer</dt><dd class="mt-0.5 text-slate-900">{{ $mailer }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">SMTP host</dt><dd class="mt-0.5 {{ ($live['host'] ?? null) ? 'break-all text-slate-900' : 'italic text-slate-500' }}">{{ $live['host'] ?? 'Not set' }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">SMTP port</dt><dd class="mt-0.5 {{ ($live['port'] ?? null) ? 'text-slate-900' : 'italic text-slate-500' }}">{{ $live['port'] ?? 'Not set' }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Encryption</dt><dd class="mt-0.5 text-slate-900">{{ $live['encryption'] ?? 'none' }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">SMTP username</dt><dd class="mt-0.5 {{ ($live['username'] ?? null) ? 'break-all text-slate-900' : 'italic text-slate-500' }}">{{ $live['username'] ?? 'Not set' }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Sender name</dt><dd class="mt-0.5 {{ ($live['from_name'] ?? null) ? 'text-slate-900' : 'italic text-slate-500' }}">{{ $live['from_name'] ?? 'Not set' }}</dd></div>
                    <div class="rounded-lg bg-slate-50 px-3.5 py-2.5 ring-1 ring-inset ring-slate-200"><dt class="text-xs font-semibold uppercase tracking-wider text-slate-600">Sender email</dt><dd class="mt-0.5 {{ ($live['from_address'] ?? null) ? 'break-all text-slate-900' : 'italic text-slate-500' }}">{{ $live['from_address'] ?? 'Not set' }}</dd></div>
                </dl>
            </div>

            {{-- Planned settings: saved intent only, never live credentials. --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <h3 class="text-lg font-semibold text-slate-900">Planned SMTP settings - not yet active</h3>
                <p class="mt-1 text-sm text-slate-600">
                    Saved for later only. They do not send email and do not change the live mailer.
                    No password field here: the password goes in the server <code>.env</code>.
                    Sender email: <strong>{{ \App\Services\EmailSettings::SENDER_EMAIL }}</strong> (locked).
                </p>
                <form method="post" action="{{ route('email-settings.update') }}" class="mt-6 space-y-6">
                    @csrf
                    <p class="text-xs text-slate-600">* Required</p>
                    <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                        <div>
                            <x-input-label for="mail_host" :value="__('SMTP host')" />
                            <x-text-input id="mail_host" name="mail_host" type="text" class="mt-1 block w-full" :value="old('mail_host', $planned['mail_host'] ?? '')" autocomplete="off" :aria-invalid="$errors->has('mail_host') ? 'true' : 'false'" :aria-describedby="$errors->has('mail_host') ? 'mail_host-error' : null" />
                            <x-input-error id="mail_host-error" class="mt-2" :messages="$errors->get('mail_host')" />
                        </div>
                        <div>
                            <x-input-label for="mail_port" :value="__('SMTP port')" />
                            <x-text-input id="mail_port" name="mail_port" type="number" min="1" max="65535" class="mt-1 block w-full" :value="old('mail_port', $planned['mail_port'] ?? '')" autocomplete="off" :aria-invalid="$errors->has('mail_port') ? 'true' : 'false'" :aria-describedby="$errors->has('mail_port') ? 'mail_port-error' : null" />
                            <x-input-error id="mail_port-error" class="mt-2" :messages="$errors->get('mail_port')" />
                        </div>
                        <div>
                            <x-input-label for="mail_username" :value="__('SMTP username')" />
                            <x-text-input id="mail_username" name="mail_username" type="text" class="mt-1 block w-full" :value="old('mail_username', $planned['mail_username'] ?? '')" autocomplete="off" :aria-invalid="$errors->has('mail_username') ? 'true' : 'false'" :aria-describedby="$errors->has('mail_username') ? 'mail_username-error' : null" />
                            <x-input-error id="mail_username-error" class="mt-2" :messages="$errors->get('mail_username')" />
                        </div>
                        <div>
                            <x-input-label for="mail_encryption" :value="__('Encryption')" />
                            <select id="mail_encryption" name="mail_encryption" class="mt-1 block w-full rounded-lg border-slate-400 shadow-sm focus:border-sky-600 focus:ring-sky-600 min-h-11" @error('mail_encryption') aria-invalid="true" aria-describedby="mail_encryption-error" @enderror>
                                <option value="" {{ old('mail_encryption', $planned['mail_encryption'] ?? null) === null || old('mail_encryption', $planned['mail_encryption'] ?? null) === '' ? 'selected' : '' }}>None</option>
                                <option value="tls" {{ old('mail_encryption', $planned['mail_encryption'] ?? null) === 'tls' ? 'selected' : '' }}>TLS</option>
                                <option value="ssl" {{ old('mail_encryption', $planned['mail_encryption'] ?? null) === 'ssl' ? 'selected' : '' }}>SSL</option>
                            </select>
                            <x-input-error id="mail_encryption-error" class="mt-2" :messages="$errors->get('mail_encryption')" />
                        </div>
                        <div>
                            <x-input-label for="mail_from_address" :value="__('Sender email (locked) *')" />
                            {{-- Round 6 P2: read-only - the sender is Haroon's locked
                                 address; the controller forces it back on save too. --}}
                            <x-text-input id="mail_from_address" name="mail_from_address" type="email" class="mt-1 block w-full bg-slate-200 text-slate-500 cursor-not-allowed" :value="\App\Services\EmailSettings::SENDER_EMAIL" required autocomplete="off" readonly :aria-invalid="$errors->has('mail_from_address') ? 'true' : 'false'" :aria-describedby="$errors->has('mail_from_address') ? 'mail_from_address-error' : null" />
                            <p class="mt-1 text-xs text-slate-600">(locked) - cannot be changed here.</p>
                            <x-input-error id="mail_from_address-error" class="mt-2" :messages="$errors->get('mail_from_address')" />
                        </div>
                        <div>
                            <x-input-label for="mail_from_name" :value="__('Sender name')" />
                            <x-text-input id="mail_from_name" name="mail_from_name" type="text" class="mt-1 block w-full" :value="old('mail_from_name', $planned['mail_from_name'] ?? '')" autocomplete="off" :aria-invalid="$errors->has('mail_from_name') ? 'true' : 'false'" :aria-describedby="$errors->has('mail_from_name') ? 'mail_from_name-error' : null" />
                            <x-input-error id="mail_from_name-error" class="mt-2" :messages="$errors->get('mail_from_name')" />
                        </div>
                    </div>
                    {{-- Alert emails: per-alert-type on/off toggles
                         (2026-12-04). These only take effect once SMTP
                         is actually enabled - while sending is OFF the
                         email is logged as pending and the in-app
                         notification is still shown; no email is ever
                         faked as sent. --}}
                    <div class="border-t border-slate-100 pt-6">
                        <h4 class="text-base font-semibold text-slate-900">Alert emails</h4>
                        <p class="mt-1 text-sm text-slate-600">Alerts also go by email, only if these switches are on and email sending is enabled.</p>
                        <div class="mt-4 space-y-3">
                            <div>
                                <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                                    <input type="hidden" name="email_alerts_enabled" value="0">
                                    <input type="checkbox" name="email_alerts_enabled" value="1" {{ old('email_alerts_enabled', $planned['email_alerts_enabled'] ?? true) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                                    <span class="ml-2 text-sm text-slate-700">Alert emails enabled (master switch)</span>
                                </label>
                            </div>
                            <div>
                                <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                                    <input type="hidden" name="email_alerts_device_offline" value="0">
                                    <input type="checkbox" name="email_alerts_device_offline" value="1" {{ old('email_alerts_device_offline', $planned['email_alerts_device_offline'] ?? true) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                                    <span class="ml-2 text-sm text-slate-700">Device offline alert - also send by email (Admin + IT)</span>
                                </label>
                            </div>
                            <div>
                                <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                                    <input type="hidden" name="email_alerts_missed_checkin" value="0">
                                    <input type="checkbox" name="email_alerts_missed_checkin" value="1" {{ old('email_alerts_missed_checkin', $planned['email_alerts_missed_checkin'] ?? true) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                                    <span class="ml-2 text-sm text-slate-700">Missed check-in alert - also send by email (the employee)</span>
                                </label>
                            </div>
                            <div>
                                <label class="inline-flex items-center min-h-11 cursor-pointer py-2">
                                    <input type="hidden" name="email_alerts_missed_checkout" value="0">
                                    <input type="checkbox" name="email_alerts_missed_checkout" value="1" {{ old('email_alerts_missed_checkout', $planned['email_alerts_missed_checkout'] ?? true) ? 'checked' : '' }} class="h-5 w-5 rounded border-slate-400 text-sky-700 shadow-sm focus:ring-sky-600">
                                    <span class="ml-2 text-sm text-slate-700">Missed check-out alert - also send by email (the employee)</span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-4">
                        <x-primary-button>{{ __('Save planned settings') }}</x-primary-button>
                    </div>
                </form>
            </div>

            {{-- Test email: refuses while sending is off - never fakes a send. --}}
            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
                <h3 class="text-lg font-semibold text-slate-900">Send test email</h3>
                <p class="mt-1 text-sm text-slate-600">Sends a test email once SMTP is enabled. Disabled while sending is off.</p>
                @if ($errors->has('email_test'))
                    <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-700" role="alert">{{ $errors->first('email_test') }}</div>
                @endif
                <form method="post" action="{{ route('email-settings.test') }}" class="mt-4">
                    @csrf
                    {{-- Round 6 P2: disabled while OFF (was always rendered
                         active, so the no-fake-send promise rested only on
                         the controller). --}}
                    @if($sendingEnabled)
                        <x-primary-button>{{ __('Send test email') }}</x-primary-button>
                    @else
                        {{-- Master Report 7 (Team 3 P1-4): bg-slate-400 white
                             text was ~2.2:1 (WCAG AA fail) + opacity-75 on
                             top. bg-slate-600 is 7:1 white-on-slate-600, so
                             the disabled label stays readable. --}}
                        <button type="submit" disabled class="inline-flex min-h-11 items-center justify-center rounded-lg bg-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 shadow-sm cursor-not-allowed">Send test email - disabled while sending is OFF</button>
                    @endif
                </form>
            </div>

        </div>
    </div>
</x-app-layout>
