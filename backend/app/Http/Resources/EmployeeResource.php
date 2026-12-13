<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => (string) $this->id, 'code' => $this->code, 'fullName' => $this->full_name,
            'departmentId' => (string) $this->department_id, 'departmentName' => $this->whenLoaded('department', fn () => $this->department->name),
            'baseSalary' => (float) $this->base_salary, 'active' => $this->active, 'archived' => $this->trashed()];
    }
}
