<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_id')->constrained('wallets')->restrictOnDelete();
            $table->foreignId('transfer_id')->nullable()->constrained('transfers')->nullOnDelete();
            $table->string('type', 30);
            $table->decimal('amount', 15, 2);
            $table->decimal('balance_before', 15, 2);
            $table->decimal('balance_after', 15, 2);
            $table->string('description', 255)->nullable();
            $table->timestamps();

            $table->index(['wallet_id', 'created_at']);
            $table->index('transfer_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE wallet_transactions ADD CONSTRAINT wallet_transactions_amount_positive CHECK (amount > 0)');
            DB::statement("ALTER TABLE wallet_transactions ADD CONSTRAINT wallet_transactions_valid_type CHECK (type IN ('opening', 'debit', 'credit', 'hold', 'hold_release', 'hold_capture'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
    }
};
