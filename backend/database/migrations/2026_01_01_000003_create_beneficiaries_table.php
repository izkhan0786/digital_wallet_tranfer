<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beneficiaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('beneficiary_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nickname', 100)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'beneficiary_user_id']);
            $table->index('beneficiary_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE beneficiaries ADD CONSTRAINT beneficiaries_no_self_reference CHECK (user_id <> beneficiary_user_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('beneficiaries');
    }
};
