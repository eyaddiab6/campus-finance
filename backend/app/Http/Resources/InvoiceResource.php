<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'studentId' => (string) $this->student_id,
            'type' => $this->type,
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'dueDate' => $this->due_date?->toDateString(),
            'status' => $this->status,
        ];
    }
}
