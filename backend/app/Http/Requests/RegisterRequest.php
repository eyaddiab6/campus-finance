<?php

namespace App\Http\Requests;

use App\Rules\UniqueAccountField;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends AccountRequest
{
    public function rules(): array
    {
        return ['foodPreference' => ['sometimes', 'string', 'in:regular,vegetarian,high-protein'],
            'fullName' => ['required', 'string', 'min:3', 'max:120'],
            'username' => ['bail', 'required', 'string', 'regex:/\A[a-z0-9_-]{3,32}\z/', new UniqueAccountField('username')],
            'email' => ['bail', 'required', 'string', 'email', 'max:255', new UniqueAccountField('email')],
            'password' => ['bail', 'required', 'string', 'confirmed', Password::min(8), function ($attribute, $value, $fail) {
                if (strlen($value) > 72) {
                    $fail('The password must not exceed 72 bytes.');
                }
            }]];
    }
}
