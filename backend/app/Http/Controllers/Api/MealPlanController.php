<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MealPlanResource;
use App\Http\Resources\MealSubscriptionResource;
use App\Models\MealPlan;
use App\Models\MealSubscription;
use App\Services\MealPlanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MealPlanController extends Controller
{
    public function index()
    {
        return MealPlanResource::collection(MealPlan::query()->where('available', true)->orderBy('price')->get());
    }

    public function subscriptions(Request $request)
    {
        return MealSubscriptionResource::collection($request->user()->mealSubscriptions()->with(['mealPlan', 'invoice'])->latest()->paginate(25));
    }

    public function subscribe(Request $request, MealPlan $mealPlan, MealPlanService $service)
    {
        try {
            $subscription = $service->subscribe($request->user(), $mealPlan);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return (new MealSubscriptionResource($subscription->load(['mealPlan', 'invoice'])))->response()->setStatusCode(201);
    }

    public function cancel(Request $request, MealSubscription $subscription)
    {
        abort_unless($subscription->student_id === $request->user()->id, 403);
        if ($subscription->status !== 'active') {
            return response()->json(['message' => 'Subscription is already inactive.'], 409);
        }
        DB::transaction(function () use ($subscription): void {
            $locked = MealSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'active') {
                throw new \DomainException('Subscription is already inactive.');
            }
            $locked->update(['status' => 'cancelled', 'cancelled_at' => now()]);
            $locked->invoice()->where('status', 'unpaid')->update(['status' => 'cancelled']);
        });

        return new MealSubscriptionResource($subscription->fresh(['mealPlan', 'invoice']));
    }
}
