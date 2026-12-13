<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_items', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('category', 64)->index();
            $table->decimal('price', 10, 2);
            $table->string('image_url', 2048)->nullable();
            $table->boolean('available')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_items');
    }
};
