<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class PaymentHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => (string) $this->id, 'source' => $this->source, 'invoiceId' => $this->invoice_id,
            'studentId' => (string) $this->student_id, 'description' => $this->description, 'amount' => (float) $this->amount,
            'currency' => 'EGP', 'method' => $this->method, 'paidAt' => Carbon::parse($this->paid_at)->toISOString(),
            'recordedBy' => $this->recorded_by === null ? null : (string) $this->recorded_by,
            'reference' => $this->external_reference, 'subscriptionId' => $this->subscription_id,
            'planId' => $this->plan_id, 'planName' => $this->plan_name];
    }
}
