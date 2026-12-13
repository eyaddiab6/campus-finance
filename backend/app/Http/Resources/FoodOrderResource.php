<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FoodOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'studentId' => (string) $this->student_id,
            'studentName' => $this->whenLoaded('student', fn () => $this->student?->name),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'foodItemId' => (string) $item->food_item_id,
                'name' => $item->foodItem?->name,
                'category' => $item->foodItem?->category,
                'quantity' => (int) $item->quantity,
                'unitPrice' => (float) $item->unit_price,
            ])->values()),
            'totalAmount' => (float) $this->total_amount,
            'status' => $this->status,
            'createdAt' => $this->created_at?->toISOString(),
        ];
    }
}
