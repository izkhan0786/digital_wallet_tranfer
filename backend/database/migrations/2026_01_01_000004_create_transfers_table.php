<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('receiver_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('status', 20);
            $table->string('idempotency_key', 100)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['sender_id', 'idempotency_key']);
            $table->index(['sender_id', 'status', 'created_at']);
            $table->index(['receiver_id', 'status', 'created_at']);
            $table->index(['sender_id', 'created_at']);
            $table->index(['status', 'expires_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE transfers ADD CONSTRAINT transfers_amount_positive CHECK (amount > 0)');
            DB::statement('ALTER TABLE transfers ADD CONSTRAINT transfers_distinct_parties CHECK (sender_id <> receiver_id)');
            DB::statement("ALTER TABLE transfers ADD CONSTRAINT transfers_valid_status CHECK (status IN ('completed', 'pending', 'cancelled', 'expired'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('transfers');
    }
};
