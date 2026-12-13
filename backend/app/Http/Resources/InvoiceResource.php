<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $payment = $this->resource->relationLoaded('payment') ? $this->payment : null;
        if ($payment) {
            $payment->setRelation('invoice', $this->resource);
        }
        $canManage = in_array($request->user()?->role, ['accounting', 'admin'], true) && $this->resource->isManageable();

        return [
            'id' => (string) $this->id,
            'studentId' => (string) $this->student_id,
            'type' => $this->type,
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'dueDate' => $this->due_date?->toDateString(),
            'status' => $this->status,
            'protected' => $this->resource->isSourceLinked(),
            'canEdit' => $canManage, 'canCancel' => $canManage, 'canPay' => $canManage,
            'payment' => $payment ? new InvoicePaymentResource($payment) : null,
            'legacyPaid' => $this->status === 'paid' && ! $payment,
            'cancelledAt' => $this->cancelled_at?->toISOString(),
        ];
    }
}
