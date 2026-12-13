<?php

namespace App\Http\Controllers\Api;

use App\Events\FoodOrderCompleted;
use App\Exceptions\InsufficientWalletBalance;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrderFilterRequest;
use App\Http\Resources\FoodOrderResource;
use App\Models\FoodOrder;
use App\Services\CartService;
use App\Services\OrderQueryService;
use App\Services\OrderService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function checkout(Request $request, CartService $cart, OrderService $orders)
    {
        $key = $request->header('Idempotency-Key');
        if (! $key || ! Str::isUuid($key)) {
            return response()->json(['message' => 'A UUID Idempotency-Key header is required.'], 422);
        }
        $key = strtolower($key);
        try {
            $result = $orders->checkout($request->user(), $cart->forCheckout($request), $key);
        } catch (InsufficientWalletBalance $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        if (! $result['replayed']) {
            $cart->clear($request);
        }

        return (new FoodOrderResource($result['order']->load('items.foodItem')))->response()->setStatusCode($result['replayed'] ? 200 : 201);
    }

    public function index(OrderFilterRequest $request, OrderQueryService $orders)
    {
        return FoodOrderResource::collection($orders->query($request->user(), $request->validated())->with('items.foodItem', 'student')->latest()->orderByDesc('id')->paginate(30)->withQueryString());
    }

    public function summary(OrderFilterRequest $request, OrderQueryService $orders)
    {
        return response()->json(['data' => $orders->summary($request->user(), $request->validated())]);
    }

    public function updateStatus(Request $request, FoodOrder $foodOrder)
    {
        $data = $request->validate(['status' => ['required', 'in:preparing,ready,completed,cancelled']]);
        $next = $data['status'];
        try {
            $order = DB::transaction(function () use ($foodOrder, $next): FoodOrder {
                $locked = FoodOrder::query()->whereKey($foodOrder->id)->lockForUpdate()->firstOrFail();
                $allowed = ['pending' => ['preparing', 'cancelled'], 'preparing' => ['ready', 'cancelled'], 'ready' => ['completed', 'cancelled'], 'completed' => [], 'cancelled' => []];
                if (! in_array($next, $allowed[$locked->status] ?? [], true)) {
                    throw new \DomainException('Invalid order status transition.');
                }
                if ($next === 'cancelled') {
                    app(WalletService::class)->refundCancelledOrder($locked);
                }
                $locked->update(['status' => $next]);

                return $locked->fresh(['items.foodItem']);
            });
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }
        if ($order->status === FoodOrder::STATUS_COMPLETED) {
            event(new FoodOrderCompleted($order));
        }

        return new FoodOrderResource($order);
    }
}
