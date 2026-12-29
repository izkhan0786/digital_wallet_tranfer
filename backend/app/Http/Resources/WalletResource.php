<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WalletResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'balance' => (string) $this->balance,
            'held_balance' => (string) $this->held_balance,
            'currency' => $this->currency,
            'instant_limit' => number_format((float) config('wallet.instant_limit', 50000), 2, '.', ''),
            'daily_limit' => number_format((float) config('wallet.daily_limit', 200000), 2, '.', ''),
            'beneficiaries' => BeneficiaryResource::collection(
                $this->whenLoaded('user', fn () => $this->user->beneficiaries)
            ),
        ];
    }
}
