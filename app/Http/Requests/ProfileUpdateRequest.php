<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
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
