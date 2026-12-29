<?php

namespace App\Console\Commands;

use App\Services\TransferService;
use Illuminate\Console\Command;

class ExpirePendingTransfersCommand extends Command
{
    protected $signature = 'transfers:expire-pending';

    protected $description = 'Expire pending transfers older than the approval window and return held balances.';

    public function handle(TransferService $transferService): int
    {
        $expiredCount = $transferService->expirePendingTransfers();

        $this->info("Expired {$expiredCount} pending transfer(s).");

        return self::SUCCESS;
    }
}
