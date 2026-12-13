<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class DepartmentRequest extends FinanceRequest
{
    protected function prepareForValidation(): void
    {
        $values = [];
        if (is_string($this->input('code'))) {
            $values['code'] = strtoupper(trim($this->input('code')));
        }
        if (is_string($this->input('name'))) {
            $values['name'] = trim($this->input('name'));
        }
        $this->merge($values);
    }

    public function rules(): array
    {
        return [
            // Codes identify the cafeteria source and cannot be reassigned after creation.
            'code' => ! $this->isMethod('post') ? ['prohibited'] : ['required', 'string', 'max:30', 'regex:/\A[A-Z0-9_-]+\z/', Rule::unique('departments', 'code')],
            'name' => [$this->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:120'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
