<?php

namespace App\Http\Requests;

use App\Rules\UniqueAccountField;

class UpdateProfileRequest extends AccountRequest
{
    public function rules(): array
    {
        return ['fullName' => ['sometimes', 'required', 'string', 'min:3', 'max:120'],
            'username' => ['bail', 'sometimes', 'required', 'string', 'regex:/\A[a-z0-9_-]{3,32}\z/', new UniqueAccountField('username', $this->user()->id)],
            'email' => ['bail', 'sometimes', 'required', 'string', 'email', 'max:255', new UniqueAccountField('email', $this->user()->id)],
            'id' => ['prohibited'], 'userId' => ['prohibited'], 'role' => ['prohibited'], 'password' => ['prohibited']];
    }
}
