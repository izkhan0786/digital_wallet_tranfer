<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Jobs\SendTransferCompletedNotification;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class TransferService
{
    /**
     * @return array{transfer: Transfer, replayed: bool}
     */
    public function initiateTransfer(
        User $sender,
        int $beneficiaryUserId,
        string $amount,
        ?string $idempotencyKey = null
    ): array {
        $normalizedKey = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? substr(trim($idempotencyKey), 0, 100)
            : null;

        if ($normalizedKey !== null) {
            $existing = Transfer::query()
                ->with(['sender:id,name,email', 'receiver:id,name,email'])
                ->where('sender_id', $sender->id)
                ->where('idempotency_key', $normalizedKey)
                ->first();

            if ($existing) {
                return ['transfer' => $existing, 'replayed' => true];
            }
        }

        if ($sender->id === $beneficiaryUserId) {
            throw new DomainException('You cannot transfer money to yourself.');
        }

        $isSavedBeneficiary = $sender->beneficiaries()
            ->where('beneficiary_user_id', $beneficiaryUserId)
            ->exists();

        if (! $isSavedBeneficiary) {
            throw new DomainException('Recipient must be one of your saved beneficiaries.');
        }

        $amountPaisa = $this->toPaisa($amount);
        if ($amountPaisa <= 0) {
            throw new DomainException('Transfer amount must be greater than zero.');
        }

        $instantLimitPaisa = $this->toPaisa((string) config('wallet.instant_limit', 50000));
        $dailyLimitPaisa = $this->toPaisa((string) config('wallet.daily_limit', 200000));
        $expiryMinutes = (int) config('wallet.pending_expiry_minutes', 15);

        try {
            $transfer = DB::transaction(function () use (
                $sender,
                $beneficiaryUserId,
                $amountPaisa,
                $instantLimitPaisa,
                $dailyLimitPaisa,
                $expiryMinutes,
                $normalizedKey
            ): Transfer {
                // Lock both wallets in ascending user_id order to prevent deadlocks.
                $userIds = [$sender->id, $beneficiaryUserId];
                sort($userIds);

                $wallets = Wallet::query()
                    ->whereIn('user_id', $userIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('user_id');

                /** @var Wallet|null $senderWallet */
                $senderWallet = $wallets->get($sender->id);
                /** @var Wallet|null $receiverWallet */
                $receiverWallet = $wallets->get($beneficiaryUserId);

                if (! $senderWallet || ! $receiverWallet) {
                    throw new DomainException('Wallet not found for one of the transfer parties.');
                }

                // Enforce daily transfer limit (counts completed + pending transfers today).
                $todayUsed = Transfer::query()
                    ->where('sender_id', $sender->id)
                    ->whereIn('status', [Transfer::STATUS_COMPLETED, Transfer::STATUS_PENDING])
                    ->where('created_at', '>=', now()->startOfDay())
                    ->sum('amount');

                $todayUsedPaisa = $this->toPaisa((string) $todayUsed);

                if (($todayUsedPaisa + $amountPaisa) > $dailyLimitPaisa) {
                    $dailyLimitFormatted = $this->fromPaisa($dailyLimitPaisa);
                    throw new DomainException("Daily transfer limit of PKR {$dailyLimitFormatted} exceeded.");
                }

                $senderBalancePaisa = $this->toPaisa((string) $senderWallet->balance);
                if ($senderBalancePaisa < $amountPaisa) {
                    throw new DomainException('Insufficient available balance.');
                }

                $amountFormatted = $this->fromPaisa($amountPaisa);
                $isInstant = $amountPaisa <= $instantLimitPaisa;

                if ($isInstant) {
                    $newSenderBalance = $this->fromPaisa($senderBalancePaisa - $amountPaisa);
                    $receiverBalancePaisa = $this->toPaisa((string) $receiverWallet->balance);
                    $newReceiverBalance = $this->fromPaisa($receiverBalancePaisa + $amountPaisa);

                    $senderWallet->balance = $newSenderBalance;
                    $senderWallet->save();

                    $receiverWallet->balance = $newReceiverBalance;
                    $receiverWallet->save();

                    $transfer = Transfer::query()->create([
                        'sender_id' => $sender->id,
                        'receiver_id' => $beneficiaryUserId,
                        'amount' => $amountFormatted,
                        'status' => Transfer::STATUS_COMPLETED,
                        'idempotency_key' => $normalizedKey,
                    ]);

                    WalletTransaction::query()->create([
                        'wallet_id' => $senderWallet->id,
                        'transfer_id' => $transfer->id,
                        'type' => WalletTransaction::TYPE_DEBIT,
                        'amount' => $amountFormatted,
                        'balance_before' => $this->fromPaisa($senderBalancePaisa),
                        'balance_after' => $newSenderBalance,
                        'description' => "Instant transfer #{$transfer->id} sent",
                    ]);

                    WalletTransaction::query()->create([
                        'wallet_id' => $receiverWallet->id,
                        'transfer_id' => $transfer->id,
                        'type' => WalletTransaction::TYPE_CREDIT,
                        'amount' => $amountFormatted,
                        'balance_before' => $this->fromPaisa($receiverBalancePaisa),
                        'balance_after' => $newReceiverBalance,
                        'description' => "Instant transfer #{$transfer->id} received",
                    ]);

                    DB::afterCommit(static function () use ($transfer): void {
                        SendTransferCompletedNotification::dispatch($transfer->id);
                    });

                    return $transfer;
                }

                // Large transfer (> PKR 50,000): hold funds and await admin approval.
                $newSenderBalance = $this->fromPaisa($senderBalancePaisa - $amountPaisa);
                $senderHeldPaisa = $this->toPaisa((string) $senderWallet->held_balance);
                $newSenderHeld = $this->fromPaisa($senderHeldPaisa + $amountPaisa);

                $senderWallet->balance = $newSenderBalance;
                $senderWallet->held_balance = $newSenderHeld;
                $senderWallet->save();

                $transfer = Transfer::query()->create([
                    'sender_id' => $sender->id,
                    'receiver_id' => $beneficiaryUserId,
                    'amount' => $amountFormatted,
                    'status' => Transfer::STATUS_PENDING,
                    'idempotency_key' => $normalizedKey,
                    'expires_at' => now()->addMinutes($expiryMinutes),
                ]);

                WalletTransaction::query()->create([
                    'wallet_id' => $senderWallet->id,
                    'transfer_id' => $transfer->id,
                    'type' => WalletTransaction::TYPE_HOLD,
                    'amount' => $amountFormatted,
                    'balance_before' => $this->fromPaisa($senderBalancePaisa),
                    'balance_after' => $newSenderBalance,
                    'description' => "Funds held for pending transfer #{$transfer->id}",
                ]);

                return $transfer;
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($normalizedKey !== null) {
                $existing = Transfer::query()
                    ->with(['sender:id,name,email', 'receiver:id,name,email'])
                    ->where('sender_id', $sender->id)
                    ->where('idempotency_key', $normalizedKey)
                    ->first();

                if ($existing) {
                    return ['transfer' => $existing, 'replayed' => true];
                }
            }

            throw $e;
        }

        $transfer->load(['sender:id,name,email', 'receiver:id,name,email']);

        return ['transfer' => $transfer, 'replayed' => false];
    }

    public function cancelTransfer(Transfer $transfer): Transfer
    {
        return DB::transaction(function () use ($transfer): Transfer {
            /** @var Transfer $lockedTransfer */
            $lockedTransfer = Transfer::query()
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTransfer->status !== Transfer::STATUS_PENDING) {
                throw new DomainException('Only pending transfers can be cancelled.', Response::HTTP_CONFLICT);
            }

            /** @var Wallet $senderWallet */
            $senderWallet = Wallet::query()
                ->where('user_id', $lockedTransfer->sender_id)
                ->lockForUpdate()
                ->firstOrFail();

            $amountPaisa = $this->toPaisa((string) $lockedTransfer->amount);
            $balanceBeforePaisa = $this->toPaisa((string) $senderWallet->balance);
            $heldBeforePaisa = $this->toPaisa((string) $senderWallet->held_balance);

            $senderWallet->balance = $this->fromPaisa($balanceBeforePaisa + $amountPaisa);
            $senderWallet->held_balance = $this->fromPaisa(max(0, $heldBeforePaisa - $amountPaisa));
            $senderWallet->save();

            $lockedTransfer->status = Transfer::STATUS_CANCELLED;
            $lockedTransfer->cancelled_at = now();
            $lockedTransfer->save();

            WalletTransaction::query()->create([
                'wallet_id' => $senderWallet->id,
                'transfer_id' => $lockedTransfer->id,
                'type' => WalletTransaction::TYPE_HOLD_RELEASE,
                'amount' => $lockedTransfer->amount,
                'balance_before' => $this->fromPaisa($balanceBeforePaisa),
                'balance_after' => $senderWallet->balance,
                'description' => "Held funds returned after cancelling transfer #{$lockedTransfer->id}",
            ]);

            return $lockedTransfer->load(['sender:id,name,email', 'receiver:id,name,email']);
        });
    }

    public function approveTransfer(Transfer $transfer, User $admin): Transfer
    {
        return DB::transaction(function () use ($transfer, $admin): Transfer {
            /** @var Transfer $lockedTransfer */
            $lockedTransfer = Transfer::query()
                ->whereKey($transfer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedTransfer->status !== Transfer::STATUS_PENDING) {
                throw new DomainException('Only pending transfers can be approved.', Response::HTTP_CONFLICT);
            }

            if ($lockedTransfer->expires_at !== null && $lockedTransfer->expires_at->isPast()) {
                throw new DomainException('This pending transfer has expired and cannot be approved.');
            }

            $userIds = [$lockedTransfer->sender_id, $lockedTransfer->receiver_id];
            sort($userIds);

            $wallets = Wallet::query()
                ->whereIn('user_id', $userIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');

            /** @var Wallet $senderWallet */
            $senderWallet = $wallets->get($lockedTransfer->sender_id);
            /** @var Wallet $receiverWallet */
            $receiverWallet = $wallets->get($lockedTransfer->receiver_id);

            $amountPaisa = $this->toPaisa((string) $lockedTransfer->amount);
            $senderHeldPaisa = $this->toPaisa((string) $senderWallet->held_balance);
            $receiverBalancePaisa = $this->toPaisa((string) $receiverWallet->balance);

            $senderWallet->held_balance = $this->fromPaisa(max(0, $senderHeldPaisa - $amountPaisa));
            $senderWallet->save();

            $newReceiverBalance = $this->fromPaisa($receiverBalancePaisa + $amountPaisa);
            $receiverWallet->balance = $newReceiverBalance;
            $receiverWallet->save();

            $lockedTransfer->status = Transfer::STATUS_COMPLETED;
            $lockedTransfer->approved_by = $admin->id;
            $lockedTransfer->approved_at = now();
            $lockedTransfer->save();

            WalletTransaction::query()->create([
                'wallet_id' => $senderWallet->id,
                'transfer_id' => $lockedTransfer->id,
                'type' => WalletTransaction::TYPE_HOLD_CAPTURE,
                'amount' => $lockedTransfer->amount,
                'balance_before' => $senderWallet->balance,
                'balance_after' => $senderWallet->balance,
                'description' => "Held funds captured for approved transfer #{$lockedTransfer->id}",
            ]);

            WalletTransaction::query()->create([
                'wallet_id' => $receiverWallet->id,
                'transfer_id' => $lockedTransfer->id,
                'type' => WalletTransaction::TYPE_CREDIT,
                'amount' => $lockedTransfer->amount,
                'balance_before' => $this->fromPaisa($receiverBalancePaisa),
                'balance_after' => $newReceiverBalance,
                'description' => "Approved transfer #{$lockedTransfer->id} received",
            ]);

            DB::afterCommit(static function () use ($lockedTransfer): void {
                SendTransferCompletedNotification::dispatch($lockedTransfer->id);
            });

            return $lockedTransfer->load(['sender:id,name,email', 'receiver:id,name,email']);
        });
    }

    public function expirePendingTransfers(): int
    {
        $expiredIds = Transfer::query()
            ->where('status', Transfer::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->pluck('id');

        $count = 0;

        foreach ($expiredIds as $transferId) {
            DB::transaction(function () use ($transferId, &$count): void {
                /** @var Transfer|null $lockedTransfer */
                $lockedTransfer = Transfer::query()
                    ->whereKey($transferId)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedTransfer || $lockedTransfer->status !== Transfer::STATUS_PENDING) {
                    return;
                }

                /** @var Wallet $senderWallet */
                $senderWallet = Wallet::query()
                    ->where('user_id', $lockedTransfer->sender_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $amountPaisa = $this->toPaisa((string) $lockedTransfer->amount);
                $balanceBeforePaisa = $this->toPaisa((string) $senderWallet->balance);
                $heldBeforePaisa = $this->toPaisa((string) $senderWallet->held_balance);

                $senderWallet->balance = $this->fromPaisa($balanceBeforePaisa + $amountPaisa);
                $senderWallet->held_balance = $this->fromPaisa(max(0, $heldBeforePaisa - $amountPaisa));
                $senderWallet->save();

                $lockedTransfer->status = Transfer::STATUS_EXPIRED;
                $lockedTransfer->save();

                WalletTransaction::query()->create([
                    'wallet_id' => $senderWallet->id,
                    'transfer_id' => $lockedTransfer->id,
                    'type' => WalletTransaction::TYPE_HOLD_RELEASE,
                    'amount' => $lockedTransfer->amount,
                    'balance_before' => $this->fromPaisa($balanceBeforePaisa),
                    'balance_after' => $senderWallet->balance,
                    'description' => "Held funds returned after transfer #{$lockedTransfer->id} expired",
                ]);

                $count++;
            });
        }

        if ($count > 0) {
            Log::info('Expired pending transfers processed', ['expired_count' => $count]);
        }

        return $count;
    }

    private function toPaisa(string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function fromPaisa(int $paisa): string
    {
        return number_format($paisa / 100, 2, '.', '');
    }
}
