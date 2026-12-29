<?php

namespace App\Jobs;

use App\Models\Transfer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendTransferCompletedNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $transferId)
    {
    }

    public function handle(): void
    {
        $transfer = Transfer::query()
            ->with(['sender:id,name,email', 'receiver:id,name,email'])
            ->find($this->transferId);

        if (! $transfer) {
            return;
        }

        Log::info('Transfer completed notification dispatched', [
            'transfer_id' => $transfer->id,
            'amount' => $transfer->amount,
            'currency' => config('wallet.currency', 'PKR'),
            'sender' => [
                'id' => $transfer->sender?->id,
                'email' => $transfer->sender?->email,
                'message' => "You sent PKR {$transfer->amount} to {$transfer->receiver?->name}.",
            ],
            'receiver' => [
                'id' => $transfer->receiver?->id,
                'email' => $transfer->receiver?->email,
                'message' => "You received PKR {$transfer->amount} from {$transfer->sender?->name}.",
            ],
        ]);
    }
}
