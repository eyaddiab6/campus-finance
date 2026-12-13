<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CafeteriaSaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'studentId' => (string) $this->student_id,
            'studentName' => $this->student->name,
            'totalAmount' => (float) $this->total_amount,
            'completedAt' => $this->updated_at->toISOString(),
            'items' => $this->items->map(fn ($item) => [
                'foodItemId' => (string) $item->food_item_id,
                'name' => $item->foodItem->name,
                'quantity' => (int) $item->quantity,
                'unitPrice' => (float) $item->unit_price,
            ])->values(),
        ];
    }
}
