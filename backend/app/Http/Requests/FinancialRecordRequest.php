<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class FinancialRecordRequest extends FinanceRequest
{
    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (['category', 'description'] as $field) {
            if (is_string($this->input($field))) {
                $values[$field] = trim($this->input($field));
            }
        }
        $this->merge($values);
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(['allocation', 'income', 'expense'])],
            'category' => ['bail', 'required', 'string', 'max:80', function ($attribute, $value, $fail) {
                if (in_array(strtolower($value), ['cafeteria', 'cafeteria sales', 'payroll', 'salary', 'salaries'], true)) {
                    $fail('This category is reserved for records read from the cafeteria or payroll source.');
                }
            }],
            'amount' => self::amountRules(),
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'description' => ['required', 'string', 'max:500'],
        ];
    }
}
