<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('food_order_id')->constrained('food_orders')->cascadeOnDelete();
            $table->foreignId('food_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->timestamps();
            $table->unique(['food_order_id', 'food_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_order_items');
    }
};
