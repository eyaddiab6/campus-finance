
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_orders', function (Blueprint $table) {
            $table->id();
            $table->string('student_id');
            $table->json('items');
            $table->decimal('total_amount', 12, 2);
            $table->enum('status', [
                'pending',
                'preparing',
                'ready',
                'completed',
                'cancelled'
            ])->default('pending');
            $table->timestamps();

            $table->index('student_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_orders');
    }
};
