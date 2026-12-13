<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('employees', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 30)->unique();
            $table->foreignUuid('department_id')->constrained()->restrictOnDelete();
            $table->string('full_name', 150);
            $table->decimal('base_salary', 14, 2);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('payroll_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('employee_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('department_id')->constrained()->restrictOnDelete();
            $table->string('employee_name', 150);
            $table->string('employee_code', 30);
            $table->string('month', 7);
            $table->decimal('base_salary', 14, 2);
            $table->decimal('shift_allowance', 14, 2);
            $table->decimal('deductions', 14, 2);
            $table->decimal('net_salary', 14, 2);
            $table->string('status', 10)->default('pending');
            $table->uuid('idempotency_key');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('paid_at')->nullable()->index();
            $table->foreignId('paid_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'month']);
            $table->unique(['created_by', 'idempotency_key']);
            $table->index(['department_id', 'month', 'status']);
        });
        Schema::create('financial_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('department_id')->constrained()->restrictOnDelete();
            $table->string('kind', 12); // allocation, income, expense
            $table->string('category', 80);
            $table->decimal('amount', 14, 2);
            $table->date('date');
            $table->string('description', 500);
            $table->uuid('idempotency_key');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['created_by', 'idempotency_key']);
            $table->index(['department_id', 'date', 'voided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_records');
        Schema::dropIfExists('payroll_records');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('departments');
    }
};
