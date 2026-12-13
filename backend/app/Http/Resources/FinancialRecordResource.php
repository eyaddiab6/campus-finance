<?php

namespace App\Http\Resources;

use App\Models\FinancialRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FinancialRecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = $this->resource;
        $source = $row instanceof FinancialRecord ? ($row->kind === 'allocation' ? 'allocation' : 'manual') : $row->source;

        return ['id' => (string) $row->id, 'departmentId' => (string) $row->department_id,
            'type' => $row->kind === 'expense' ? 'expense' : 'income', 'kind' => $row->kind, 'source' => $source,
            'category' => $row->category, 'amount' => (float) $row->amount,
            'date' => $row instanceof FinancialRecord ? $row->date->toDateString() : $row->date,
            'description' => $row->description, 'status' => $row->voided_at ? 'voided' : 'posted',
            'readOnly' => in_array($source, ['payroll', 'cafeteria-sale'], true),
            'createdBy' => $row->created_by === null ? null : (string) $row->created_by];
    }
}
