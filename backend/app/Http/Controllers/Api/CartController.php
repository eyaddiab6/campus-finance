<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FoodItem;
use App\Services\CartService;
use App\Services\Money;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function show(Request $request, CartService $cart)
    {
        $lines = $cart->lines($request);
        $totalCents = array_reduce($lines, fn ($sum, $line) => $sum + Money::cents($line['foodItem']->price) * $line['quantity'], 0);

        return response()->json(['data' => ['items' => array_map(fn ($line) => ['foodItem' => ['id' => (string) $line['foodItem']->id, 'name' => $line['foodItem']->name, 'category' => $line['foodItem']->category, 'price' => (float) $line['foodItem']->price, 'available' => $line['foodItem']->available], 'quantity' => $line['quantity']], $lines), 'total' => (float) Money::decimal($totalCents)]]);
    }

    public function put(Request $request, string $foodItem, CartService $cart)
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:99']]);
        $item = FoodItem::query()->findOrFail($foodItem);
        if (! $item->available && $data['quantity'] > 0) {
            return response()->json(['message' => 'This item is unavailable.'], 422);
        }
        $cart->set($request, $foodItem, $data['quantity']);

        return $this->show($request, $cart);
    }

    public function remove(Request $request, string $foodItem, CartService $cart)
    {
        $cart->set($request, $foodItem, 0);

        return $this->show($request, $cart);
    }

    public function add(Request $request, string $foodItem, CartService $cart)
    {
        $data = $request->validate(['quantity' => ['sometimes', 'integer', 'min:1', 'max:99']]);
        $item = FoodItem::query()->findOrFail($foodItem);
        if (! $item->available) {
            return response()->json(['message' => 'This item is unavailable.'], 422);
        }
        $current = $cart->forCheckout($request)[$foodItem] ?? 0;
        $next = $current + ($data['quantity'] ?? 1);
        if ($next > 99) {
            return response()->json(['message' => 'Maximum quantity per item is 99.'], 422);
        }
        $cart->set($request, $foodItem, $next);

        return $this->show($request, $cart);
    }
}
