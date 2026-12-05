<?php
// Email (SMTP) ki planned setting — live sending abhi OFF hai (MAIL_MAILER=log).
namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\EmailSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Email Settings (Haroon, 2026-12-04): email ka OPTION ab maujood hai,
 * live sending baad mein aayegi.
 *
 * - Sirf Admin ka page hai (gate manage-email-settings).
 * - Saaf status dikhata hai: jab tak MAIL_MAILER=log hai, sending OFF hai.
 * - update() sirf PLANNED SMTP settings save karta hai (password ka field
 *   kahin nahi hai — SMTP password baad mein server ki .env mein Haroon
 *   daalega). Save karne se live kuch nahi badalta.
 * - test() jab tak sending OFF hai, email bhejne se mana kar deta hai aur
 *   koshish audit karta hai; jab sending ON ho to Admin ko ASLI test email bhejta hai.
 * - In-app (database) notifications ka is page se koi lena dena nahi.
 */
class EmailSettingsController extends Controller
{
    /**
     * Email settings page dikhata hai — live sending status, live SMTP values aur planned settings.
     */
    public function index(): View
    {
        Gate::authorize('manage-email-settings');

        return view('email-settings.index', [
            'sendingEnabled' => EmailSettings::isSendingEnabled(),
            'mailer' => config('mail.default', 'log'),
            'live' => [
                'host' => config('mail.mailers.smtp.host'),
                'port' => config('mail.mailers.smtp.port'),
                'encryption' => config('mail.mailers.smtp.encryption'),
                'username' => config('mail.mailers.smtp.username'),
                'from_address' => config('mail.from.address'),
                'from_name' => config('mail.from.name'),
            ],
            'planned' => EmailSettings::all(),
        ]);
    }

    /**
     * Planned SMTP settings save karta hai — sender Haroon ke address par locked hai; save karna audit hota hai.
     */
    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('manage-email-settings');

        $validated = $request->validate([
            'mail_host' => ['required', 'string', 'max:255'],
            'mail_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_encryption' => ['nullable', 'in:tls,ssl'],
            'mail_from_address' => ['required', 'email', 'max:255'],
            'mail_from_name' => ['required', 'string', 'max:255'],
            // Alert emails (2026-12-04): AlertMailer ke liye har alert type ka on/off.
            // Yeh sirf tab asar karte hain jab SMTP asal mein ON ho — jab tak sending
            // OFF hai, email pending keh kar log hoti hai, sent keh kar fake nahi ki jati.
            // Haroon ne tay kiya hai: saare alerts sirf email se jayenge, WhatsApp/SMS se nahi.
            'email_alerts_enabled' => ['nullable', 'boolean'],
            'email_alerts_device_offline' => ['nullable', 'boolean'],
        ]);

        // Checkbox unchecked ho to submit hi nahi hota — form hidden 0 bhejta hai,
        // lekin boolean() se parhna har haal mein mehfooz hai.
        $validated['email_alerts_enabled'] = $request->boolean('email_alerts_enabled');
        $validated['email_alerts_device_offline'] = $request->boolean('email_alerts_device_offline');

        // Sender Haroon ke address par locked hai — form field read-only hai, aur
        // badla hua POST bhi yahan wapas usi par kar diya jata hai, taake
        // saved sender kabhi badal na sake.
        $validated['mail_from_address'] = EmailSettings::SENDER_EMAIL;

        $old = EmailSettings::all();
        EmailSettings::save($validated);

        AuditLog::record('email-settings.updated', $request->user(), $old, EmailSettings::all());

        return back()->with('success', 'Planned email settings saved. Email sending is still OFF — SMTP will be enabled later.');
    }

    /**
     * "Send test email" — sirf tab mana karta hai jab sending asal mein OFF ho.
     * Jab sending ON ho (asli mailer — dekhein EmailSettings::isSendingEnabled()),
     * to jis Admin ne click kiya usi ki login email par ASLI test email bhejta hai,
     * locked sender se, aur nateeja audit karta hai. Kabhi fake send nahi,
     * aur kabhi kamyabi ka dawa nahi jab server se kuch gaya hi na ho.
     * Test email hamesha us Admin ko jata hai jis ne button dabaiya — kisi aur ko nahi.
     */
    public function test(Request $request): RedirectResponse
    {
        Gate::authorize('manage-email-settings');

        if (! EmailSettings::isSendingEnabled()) {
            AuditLog::record('email.test_blocked', $request->user(), null, ['mailer' => config('mail.default', 'log')]);

            return back()->withErrors([
                'email_test' => 'Email sending is not enabled yet — SMTP will be configured later. No email was sent.',
            ]);
        }

        $admin = $request->user();
        try {
            \Illuminate\Support\Facades\Mail::to($admin->email)->send(new \App\Mail\AlertMail(
                'Test email — Biometric Attendance',
                [
                    'This is a test email from the Biometric Attendance system (FAST NUCES CFD).',
                    'If you received this, SMTP sending works. Sender: '.\App\Services\EmailSettings::SENDER_EMAIL.'.',
                ],
                null,
                null
            ));
        } catch (\Throwable $e) {
            AuditLog::record('email.test_failed', $admin, null, ['mailer' => config('mail.default', 'log'), 'error' => $e->getMessage()]);

            return back()->withErrors([
                'email_test' => 'Test email could not be sent: '.$e->getMessage(),
            ]);
        }

        AuditLog::record('email.test_sent', $admin, null, ['mailer' => config('mail.default', 'log'), 'to' => $admin->email]);

        return back()->with('success', 'Test email sent to '.$admin->email.'.');
    }
}
