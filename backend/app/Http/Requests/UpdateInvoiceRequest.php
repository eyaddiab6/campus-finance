<?php

namespace App\Http\Requests;

class UpdateInvoiceRequest extends FinanceRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('description'))) {
            $this->merge(['description' => trim($this->input('description'))]);
        }
    }

    public function rules(): array
    {
        return ['description' => ['sometimes', 'required', 'string', 'min:3', 'max:180'],
            'amount' => ['sometimes', ...self::amountRules()], 'dueDate' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'studentId' => ['prohibited'], 'type' => ['prohibited'], 'status' => ['prohibited'], 'sourceType' => ['prohibited'], 'sourceId' => ['prohibited']];
    }
}
