<?php

namespace App\Services;

use App\Models\MealPlan;
use App\Models\MealSubscription;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MealPlanService
{
    /** @return array{subscription: MealSubscription, replayed: bool} */
    public function subscribe(User $student, string $planId, string $key): array
    {
        if (! Str::isUuid($key)) {
            throw new \DomainException('A UUID Idempotency-Key is required.');
        }
        $key = strtolower($key);

        return DB::transaction(function () use ($student, $planId, $key): array {
            // Checkout and top-ups also acquire the student lock first.
            $lockedStudent = User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $existing = MealSubscription::query()->where('student_id', $lockedStudent->id)->where('idempotency_key', $key)->first();
            if ($existing) {
                if ($existing->meal_plan_id !== $planId && $existing->meal_plan_id !== MealPlan::query()->whereKey($planId)->value('id')) {
                    throw new \DomainException('This idempotency key was already used for a different meal plan.');
                }

                return ['subscription' => $existing->load(['mealPlan', 'invoice', 'walletTransaction']), 'replayed' => true];
            }

            $plan = MealPlan::query()->whereKey($planId)->lockForUpdate()->firstOrFail();
            if (! $plan->available) {
                throw new \DomainException('This meal plan is unavailable.');
            }
            $today = Carbon::today();
            $active = MealSubscription::query()->where('student_id', $lockedStudent->id)->where('status', 'active')->whereDate('end_date', '>=', $today)->exists();
            if ($active) {
                throw new \DomainException('You already have an active meal plan.');
            }
            if ($plan->duration_days < 1) {
                throw new \DomainException('This meal plan has an invalid duration.');
            }

            $amountCents = Money::cents($plan->price);
            $id = (string) Str::uuid();
            $end = $today->copy()->addDays($plan->duration_days - 1);
            // The helper's nested transaction shares this outer database transaction.
            $wallet = app(WalletService::class)->debitForMealPlan($lockedStudent, $amountCents, $id);
            $payment = $wallet->transactions()->where('reference_type', WalletTransaction::REFERENCE_MEAL_SUBSCRIPTION)->where('reference_id', $id)->firstOrFail();

            $subscription = MealSubscription::query()->create([
                'id' => $id, 'student_id' => $lockedStudent->id, 'meal_plan_id' => $plan->id,
                'invoice_id' => null, 'idempotency_key' => $key,
                'wallet_transaction_id' => $payment->id, 'paid_amount' => Money::decimal($amountCents),
                'start_date' => $today->toDateString(),
                'end_date' => $end->toDateString(), 'status' => 'active',
            ]);

            return ['subscription' => $subscription->load(['mealPlan', 'invoice', 'walletTransaction']), 'replayed' => false];
        }, attempts: 3);
    }
}
