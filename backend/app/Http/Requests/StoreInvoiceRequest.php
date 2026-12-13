<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StoreInvoiceRequest extends FinanceRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('description'))) {
            $this->merge(['description' => trim($this->input('description'))]);
        }
    }

    public function rules(): array
    {
        return ['studentId' => ['required', 'integer', 'min:1', Rule::exists('users', 'id')->where('role', 'student')],
            'type' => ['required', Rule::in(['tuition'])], 'description' => ['required', 'string', 'min:3', 'max:180'],
            'amount' => self::amountRules(), 'dueDate' => ['required', 'date_format:Y-m-d'],
            'status' => ['prohibited'], 'sourceType' => ['prohibited'], 'sourceId' => ['prohibited']];
    }
}
