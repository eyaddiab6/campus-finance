<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WalletTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'walletId' => (string) $this->wallet_id,
            'type' => $this->type,
            'amount' => (float) $this->amount,
            'date' => $this->created_at->toISOString(),
            'description' => $this->description,
        ];
    }
}
