<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->uuid('creation_key')->nullable();
            $table->string('creation_fingerprint', 64)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unique(['created_by', 'creation_key']);
        });
        Schema::create('invoice_payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('invoice_id')->unique()->constrained('invoices')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 24);
            $table->string('external_reference', 100)->nullable();
            $table->timestamp('paid_at')->index();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->uuid('idempotency_key');
            $table->timestamps();
            $table->unique(['recorded_by', 'idempotency_key']);
            $table->unique(['method', 'external_reference']);
            $table->index(['student_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropForeign(['created_by']);
            $table->dropForeign(['cancelled_by']);
            $table->dropUnique(['created_by', 'creation_key']);
            $table->dropColumn(['created_by', 'creation_key', 'creation_fingerprint', 'cancelled_at', 'cancelled_by']);
        });
    }
};
