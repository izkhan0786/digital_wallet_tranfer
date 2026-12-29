<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sender' => [
                'id' => $this->sender?->id ?? $this->sender_id,
                'name' => $this->sender?->name,
                'email' => $this->sender?->email,
            ],
            'receiver' => [
                'id' => $this->receiver?->id ?? $this->receiver_id,
                'name' => $this->receiver?->name,
                'email' => $this->receiver?->email,
            ],
            'amount' => (string) $this->amount,
            'currency' => config('wallet.currency', 'PKR'),
            'status' => $this->status,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
