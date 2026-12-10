<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MealSubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'studentId' => (string) $this->student_id,
            'mealPlanId' => (string) $this->meal_plan_id,
            'invoiceId' => (string) $this->invoice_id,
            'startDate' => $this->start_date?->toDateString(),
            'endDate' => $this->end_date?->toDateString(),
            'status' => $this->status,
            'plan' => $this->whenLoaded('mealPlan', fn () => (new MealPlanResource($this->mealPlan))->toArray($request)),
            'invoice' => $this->whenLoaded('invoice', fn () => (new InvoiceResource($this->invoice))->toArray($request)),
        ];
    }
}
