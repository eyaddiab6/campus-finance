<?php

namespace App\Services;

use App\Models\FoodItem;
use Illuminate\Http\Request;

class CartService
{
    public function lines(Request $request): array
    {
        $cart = $this->cart($request);
        $ids = array_keys($cart);

        return FoodItem::query()->whereIn('id', $ids)->get()->map(fn (FoodItem $item) => [
            'foodItem' => $item,
            'quantity' => (int) $cart[$item->id],
        ])->all();
    }

    public function set(Request $request, string $id, int $quantity): void
    {
        if ($quantity < 0 || $quantity > 99) {
            throw new \DomainException('Cart quantity must be between 0 and 99.');
        }
        $cart = $this->cart($request);
        if ($quantity === 0) {
            unset($cart[$id]);
        } else {
            $cart[$id] = $quantity;
        }
        $request->session()->put($this->key($request), $cart);
    }

    public function forCheckout(Request $request): array
    {
        return $this->cart($request);
    }

    public function clear(Request $request): void
    {
        $request->session()->forget($this->key($request));
    }

    private function cart(Request $request): array
    {
        return $request->session()->get($this->key($request), []);
    }

    private function key(Request $request): string
    {
        return 'cart.user.'.$request->user()->id;
    }
}
