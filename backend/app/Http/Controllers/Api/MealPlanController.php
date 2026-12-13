<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InsufficientWalletBalance;
use App\Http\Controllers\Controller;
use App\Http\Resources\MealPlanResource;
use App\Http\Resources\MealSubscriptionResource;
use App\Models\MealPlan;
use App\Models\MealSubscription;
use App\Services\MealPlanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MealPlanController extends Controller
{
    public function index()
    {
        return MealPlanResource::collection(MealPlan::query()->where('available', true)->orderBy('price')->get());
    }

    public function subscriptions(Request $request)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $current = $request->user()->mealSubscriptions()->where('status', 'active')->whereDate('end_date', '>=', today())->with(['mealPlan', 'invoice', 'walletTransaction'])->latest()->orderByDesc('id')->first();

        return MealSubscriptionResource::collection($request->user()->mealSubscriptions()->with(['mealPlan', 'invoice', 'walletTransaction'])->latest()->orderByDesc('id')->paginate(25)->withQueryString())->additional(['currentSubscription' => $current ? new MealSubscriptionResource($current) : null]);
    }

    public function subscribe(Request $request, string $mealPlan, MealPlanService $service)
    {
        $key = $request->header('Idempotency-Key');
        if (! $key || ! Str::isUuid($key)) {
            return response()->json(['message' => 'A UUID Idempotency-Key header is required.'], 422);
        }
        try {
            $result = $service->subscribe($request->user(), $mealPlan, $key);
        } catch (InsufficientWalletBalance $e) {
            return response()->json(['message' => 'Your wallet balance is insufficient for this meal plan.', 'code' => 'INSUFFICIENT_WALLET_BALANCE'], 422);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return (new MealSubscriptionResource($result['subscription']))->response()->setStatusCode($result['replayed'] ? 200 : 201);
    }

    public function cancel(Request $request, MealSubscription $subscription)
    {
        abort_unless($subscription->student_id === $request->user()->id, 403);
        if ($subscription->effectiveStatus() !== 'active') {
            return response()->json(['message' => 'Subscription is already inactive.'], 409);
        }
        try {
            DB::transaction(function () use ($subscription): void {
                $locked = MealSubscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
                if ($locked->effectiveStatus() !== 'active') {
                    throw new \DomainException('Subscription is already inactive.');
                }
                $locked->update(['status' => 'cancelled', 'cancelled_at' => now()]);
                $locked->invoice()->where('status', 'unpaid')->update(['status' => 'cancelled']);
            });
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return new MealSubscriptionResource($subscription->fresh(['mealPlan', 'invoice', 'walletTransaction']));
    }
}
