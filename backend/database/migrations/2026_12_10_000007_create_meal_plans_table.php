<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_plans', function (Blueprint $table): void {
            $table->string('id', 32)->primary();
            $table->string('name', 100);
            $table->decimal('price', 10, 2);
            $table->unsignedSmallInteger('duration_days');
            $table->unsignedSmallInteger('meals_included');
            $table->boolean('available')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_plans');
    }
};
