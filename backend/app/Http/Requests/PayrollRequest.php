<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class PayrollRequest extends FinanceRequest
{
    public function rules(): array
    {
        return [
            // Archived employees can still replay an already successful request; the service
            // rejects new payroll for them after checking the request key under locks.
            'employeeId' => ['required', 'uuid', Rule::exists('employees', 'id')],
            'month' => ['required', 'date_format:Y-m'],
            'shiftAllowance' => self::amountRules(false),
            'deductions' => self::amountRules(false),
        ];
    }
}
