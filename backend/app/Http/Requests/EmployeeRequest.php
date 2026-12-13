<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class EmployeeRequest extends FinanceRequest
{
    protected function prepareForValidation(): void
    {
        $values = [];
        if (is_string($this->input('code'))) {
            $values['code'] = strtoupper(trim($this->input('code')));
        }
        if (is_string($this->input('fullName'))) {
            $values['fullName'] = trim($this->input('fullName'));
        }
        $this->merge($values);
    }

    public function rules(): array
    {
        $updating = ! $this->isMethod('post');
        $presence = $updating ? 'sometimes' : 'required';

        return [
            'code' => [$presence, 'string', 'max:30', 'regex:/\A[A-Z0-9_-]+\z/', Rule::unique('employees', 'code')->ignore($this->route('employee')?->id)],
            'fullName' => [$presence, 'string', 'max:150'],
            'departmentId' => [$presence, 'uuid', Rule::exists('departments', 'id')->where('active', true)],
            'baseSalary' => $updating ? ['sometimes', ...self::amountRules()] : self::amountRules(),
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
