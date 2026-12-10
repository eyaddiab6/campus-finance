<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MealPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'name' => $this->name,
            'price' => (float) $this->price,
            'durationDays' => (int) $this->duration_days,
            'mealsIncluded' => (int) $this->meals_included,
            'available' => (bool) $this->available,
        ];
    }
}
