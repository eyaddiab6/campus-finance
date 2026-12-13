<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class RecordInvoicePaymentRequest extends FinanceRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reference'))) {
            $value = trim($this->input('reference'));
            $this->merge(['reference' => $value === '' ? null : $value]);
        }
    }

    public function rules(): array
    {
        return ['method' => ['sometimes', 'required', Rule::in(['demo-manual', 'cash', 'bank-transfer'])],
            'reference' => ['sometimes', 'nullable', 'string', 'max:100']];
    }
}
