<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PayrollRecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => (string) $this->id, 'employeeId' => (string) $this->employee_id,
            'employeeName' => $this->employee_name, 'employeeCode' => $this->employee_code,
            'departmentId' => (string) $this->department_id, 'departmentName' => $this->whenLoaded('department', fn () => $this->department->name),
            'month' => $this->month, 'baseSalary' => (float) $this->base_salary, 'shiftAllowance' => (float) $this->shift_allowance,
            'deductions' => (float) $this->deductions, 'netSalary' => (float) $this->net_salary, 'status' => $this->status,
            'createdBy' => (string) $this->created_by, 'paidBy' => $this->paid_by === null ? null : (string) $this->paid_by,
            'paidAt' => $this->paid_at?->toISOString()];
    }
}
