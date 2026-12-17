<?php

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PasswordUpdateRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Someone who signed up with Google or Microsoft has no password
            // yet, so they set one without typing a current one.
            'current_password' => $this->user()?->hasPassword() ? $this->currentPasswordRules() : ['nullable'],
            'password' => $this->passwordRules(),
        ];
    }
}
