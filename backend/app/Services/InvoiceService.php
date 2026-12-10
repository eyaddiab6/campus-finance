<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\MealPlan;
use App\Models\User;
use Illuminate\Support\Str;

class InvoiceService
{
    public function createMealPlanInvoice(
        User $student,
        MealPlan $plan,
        string $subscriptionId,
        string $dueDate,
    ): Invoice {
        return Invoice::query()->firstOrCreate(
            [
                'source_type' => 'meal-plan-subscription',
                'source_id' => $subscriptionId,
            ],
            [
                'id' => (string) Str::uuid(),
                'student_id' => $student->id,
                'type' => 'meal-plan',
                'description' => 'Meal plan: '.$plan->name,
                'amount' => $plan->price,
                'due_date' => $dueDate,
                'status' => Invoice::STATUS_UNPAID,
            ],
        );
    }
}
