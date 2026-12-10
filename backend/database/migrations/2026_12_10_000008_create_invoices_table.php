<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 24)->index();
            $table->string('description', 180);
            $table->decimal('amount', 12, 2);
            $table->date('due_date');
            $table->string('status', 24)->default('unpaid')->index();
            $table->string('source_type', 48)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->timestamps();
            $table->unique(['source_type', 'source_id']);
            $table->index(['student_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
