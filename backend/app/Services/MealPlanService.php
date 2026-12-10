<?php

namespace App\Services;

use App\Models\MealPlan;
use App\Models\MealSubscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MealPlanService
{
    public function subscribe(User $student, MealPlan $plan): MealSubscription
    {
        return DB::transaction(function () use ($student, $plan): MealSubscription {
            User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $today = Carbon::today();
            $active = MealSubscription::query()->where('student_id', $student->id)->where('status', 'active')->whereDate('end_date', '>=', $today)->exists();
            if ($active) {
                throw new \DomainException('You already have an active meal plan.');
            }
            if (! $plan->available) {
                throw new \DomainException('This meal plan is unavailable.');
            }
            $id = (string) Str::uuid();
            $end = $today->copy()->addDays($plan->duration_days);
            $invoice = app(InvoiceService::class)->createMealPlanInvoice($student, $plan, $id, $end->toDateString());

            return MealSubscription::query()->create([
                'id' => $id, 'student_id' => $student->id, 'meal_plan_id' => $plan->id,
                'invoice_id' => $invoice->id, 'start_date' => $today->toDateString(),
                'end_date' => $end->toDateString(), 'status' => 'active',
            ]);
        }, attempts: 3);
    }
}
