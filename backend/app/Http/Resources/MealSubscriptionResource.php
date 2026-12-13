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
            'invoiceId' => $this->invoice_id === null ? null : (string) $this->invoice_id,
            'startDate' => $this->start_date?->toDateString(),
            'endDate' => $this->end_date?->toDateString(),
            'status' => $this->resource->effectiveStatus(),
            'plan' => $this->whenLoaded('mealPlan', fn () => (new MealPlanResource($this->mealPlan))->toArray($request)),
            'invoice' => $this->whenLoaded('invoice', fn () => (new InvoiceResource($this->invoice))->toArray($request)),
            'payment' => $this->whenLoaded('walletTransaction', fn () => [
                'transactionId' => (string) $this->walletTransaction->id,
                'walletId' => (string) $this->walletTransaction->wallet_id,
                'amount' => (float) $this->paid_amount,
                'currency' => 'EGP',
                'method' => 'wallet',
                'paidAt' => $this->walletTransaction->created_at->toISOString(),
            ]),
        ];
    }
}
