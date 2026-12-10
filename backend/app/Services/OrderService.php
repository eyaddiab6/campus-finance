<?php

namespace App\Services;

use App\Models\FoodItem;
use App\Models\FoodOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderService
{
    public function checkout(User $student, array $cart, string $key): array
    {
        return DB::transaction(function () use ($student, $cart, $key): array {
            $user = User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $existing = FoodOrder::query()->where('student_id', $user->id)->where('idempotency_key', $key)->with('items')->first();
            if ($existing) {
                return ['order' => $existing, 'replayed' => true];
            }
            if (! $cart) {
                throw new \DomainException('Your cart is empty.');
            }

            $items = FoodItem::query()->whereIn('id', array_keys($cart))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($items->count() !== count($cart)) {
                throw new \DomainException('One or more food items no longer exist.');
            }
            $totalCents = 0;
            foreach ($cart as $id => $quantity) {
                $item = $items->get($id);
                if (! $item->available) {
                    throw new \DomainException($item->name.' is unavailable.');
                }
                $totalCents += Money::cents($item->price) * (int) $quantity;
            }
            if ($totalCents < 1) {
                throw new \DomainException('The order total must be greater than zero.');
            }
            $orderId = (string) Str::uuid();
            app(WalletService::class)->debitForOrder($user, $totalCents, $orderId);
            $order = FoodOrder::query()->create([
                'id' => $orderId, 'student_id' => $user->id, 'idempotency_key' => $key,
                'status' => FoodOrder::STATUS_PENDING, 'total_amount' => Money::decimal($totalCents),
            ]);
            foreach ($cart as $id => $quantity) {
                $item = $items->get($id);
                $order->items()->create(['food_item_id' => $id, 'quantity' => $quantity, 'unit_price' => $item->price]);
            }

            return ['order' => $order->load('items.foodItem'), 'replayed' => false];
        }, attempts: 3);
    }
}
