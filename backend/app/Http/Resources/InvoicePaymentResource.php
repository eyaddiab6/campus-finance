<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoicePaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => (string) $this->id, 'source' => 'invoice-payment', 'invoiceId' => (string) $this->invoice_id,
            'studentId' => (string) $this->student_id, 'description' => $this->invoice->description,
            'amount' => (float) $this->amount, 'currency' => 'EGP', 'paidAt' => $this->paid_at->toISOString(),
            'recordedBy' => (string) $this->recorded_by, 'method' => $this->method, 'reference' => $this->external_reference,
            'subscriptionId' => null, 'planId' => null, 'planName' => null];
    }
}
