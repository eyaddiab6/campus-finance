<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meal_subscriptions', function (Blueprint $table): void {
            // Nullable additions keep historical invoice-funded subscriptions intact.
            $table->uuid('idempotency_key')->nullable();
            $table->decimal('paid_amount', 12, 2)->nullable();
            $table->foreignId('wallet_transaction_id')->nullable()->unique()->constrained('wallet_transactions')->restrictOnDelete();
            $table->unique(['student_id', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::table('meal_subscriptions', function (Blueprint $table): void {
            $table->dropForeign(['wallet_transaction_id']);
            $table->dropUnique(['wallet_transaction_id']);
            $table->dropUnique(['student_id', 'idempotency_key']);
            $table->dropColumn(['idempotency_key', 'paid_amount', 'wallet_transaction_id']);
        });
    }
};
