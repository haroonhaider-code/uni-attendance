<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Haroon (voice call 2026-12-04): a plain Employee is VIEW-ONLY —
     * their name and email are HR-record data, changed only by HR or
     * their department head. Force the stored values back BEFORE
     * validation runs, so a crafted PATCH can never change them (and
     * the email-change password rule never fires on a change that
     * will not happen). Admin / HR / IT / Department Manager keep
     * editing their own login name/email as before.
     */
    protected function prepareForValidation(): void
    {
        $user = $this->user();

        if ($user && ! ($user->isAdmin() || $user->isHr() || $user->isIt() || $user->isDepartmentManager())) {
            $this->merge(['name' => $user->name, 'email' => $user->email]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            // Master Report 7 (Team 4 P1-2): changing the account email
            // needs the CURRENT password. Without it, anyone with an
            // unattended logged-in session could point the account at
            // an attacker address and take it over via Forgot Password
            // (email verification is unenforced until SMTP is decided —
            // see User::$email_verified_at / DEPLOY.md — so the password
            // check is the lock on this path). Only required when the
            // email actually changes; a name-only save needs nothing.
            'current_password' => [
                Rule::requiredIf(fn () => $this->input('email') !== $this->user()->email),
                'current_password',
            ],
            // Email notifications preference (Haroon, 2026-12-04):
            // stored now, not acted on yet — sending is OFF.
            'email_notifications' => ['sometimes', 'boolean'],
        ];
    }
}
