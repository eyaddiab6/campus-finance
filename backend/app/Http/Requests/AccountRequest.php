<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class AccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (['email', 'username', 'fullName'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim($this->input($field));
                $data[$field] = $field === 'fullName' ? $value : strtolower($value);
            }
        }
        $this->merge($data);
    }
}
