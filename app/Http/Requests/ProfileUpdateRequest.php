<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Profile update request (FormRequest): profile form ki validation. ProfileController
 * is ko bulata hai — prepareForValidation() name/email ko stored values par wapas
 * force karta hai (login pehchan profile form se nahi badal sakti), rules() name,
 * email, current_password aur email_notifications check karta hai.
 */
class ProfileUpdateRequest extends FormRequest
{
    /**
     * Validation se PEHLE chalta hai: koi bhi apni login pehchan (name/email) profile form
     * se nahi badal sakta — Admin / HR / IT / Department Manager bhi nahi.
     * Wajah: warna koi apna login name/email yahan se badal kar employee-record wali
     * self-edit rok ko bypass kar deta (EmployeeController /employees/{id} self-edit par
     * name/email/shift wapas force karta hai).
     * Is liye bheje gaye name/email ko stored values se badal diya jata hai, taake banaya
     * hua PATCH bhi kuch na badal sake — aur email badalne wala password rule bhi us
     * change par nahi chalta jo hoga hi nahi.
     * Pehchan badalni ho to employee edit wale raste se hogi. email_notifications ki
     * pasand ko haath nahi lagaya jata.
     */
    protected function prepareForValidation(): void
    {
        $user = $this->user();

        if ($user) {
            $this->merge(['name' => $user->name, 'email' => $user->email]);
        }
    }

    /**
     * Profile form ke validation rules: name zaroori (string, max 255); email zaroori, chhote haroof, sahi format, max 255, aur doosre user ki email nahi ho sakti.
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
            // Account ki email badalne ke liye MAUJOODA password zaroori hai.
            // Wajah: warna koi khula hua logged-in session milne par account ki email kisi aur
            // pate par badal kar Forgot Password se account par qabza kar leta (email
            // verification abhi laagu nahi — SMTP ka faisla baaki hai — is liye password check
            // hi is raste ka taala hai).
            // Yeh rule sirf tab chalta hai jab email asal mein badle; sirf name badalne par
            // kuch nahi chahiye.
            // (prepareForValidation() name/email wapas force karta hai, is liye yeh rule aam tor par yahan kabhi fire nahi hota — phir bhi hifazat ke liye maujood hai.)
            'current_password' => [
                Rule::requiredIf(fn () => $this->input('email') !== $this->user()->email),
                'current_password',
            ],
            // Email notifications ki pasand (Haroon, 2026-12-04): abhi sirf save hoti hai,
            // us par amal abhi nahi hota — email bhejna OFF hai.
            'email_notifications' => ['sometimes', 'boolean'],
        ];
    }
}
