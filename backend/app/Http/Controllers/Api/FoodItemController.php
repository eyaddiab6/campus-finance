<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FoodItemResource;
use App\Models\FoodItem;
use Illuminate\Http\Request;

class FoodItemController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'search' => ['sometimes', 'string', 'max:100'], 'category' => ['sometimes', 'string', 'max:60'], 'available' => ['sometimes', 'boolean']]);

        $categories = FoodItem::query()->when(($filters['available'] ?? true), fn ($q) => $q->where('available', true))->distinct()->orderBy('category')->pluck('category');

        return FoodItemResource::collection(FoodItem::query()->when(($filters['available'] ?? true), fn ($q) => $q->where('available', true))->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($sub) => $sub->where('name', 'like', '%'.$v.'%')->orWhere('category', 'like', '%'.$v.'%')))->when($filters['category'] ?? null, fn ($q, $v) => $q->where('category', $v))->orderBy('category')->orderBy('name')->orderBy('id')->paginate(50)->withQueryString())->additional(['meta' => ['categories' => $categories]]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'category' => ['required', 'string', 'max:60'], 'price' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:100000'], 'imageUrl' => ['nullable', 'url', 'max:2048'], 'available' => ['sometimes', 'boolean']]);
        $item = FoodItem::query()->create(['name' => $data['name'], 'category' => $data['category'], 'price' => $data['price'], 'image_url' => $data['imageUrl'] ?? null, 'available' => $data['available'] ?? true]);

        return (new FoodItemResource($item))->response()->setStatusCode(201);
    }

    public function update(Request $request, FoodItem $foodItem)
    {
        $data = $request->validate(['name' => ['sometimes', 'required', 'string', 'max:120'], 'category' => ['sometimes', 'required', 'string', 'max:60'], 'price' => ['sometimes', 'required', 'numeric', 'gt:0', 'decimal:0,2', 'max:100000'], 'imageUrl' => ['sometimes', 'nullable', 'url', 'max:2048'], 'available' => ['sometimes', 'boolean']]);
        $foodItem->update(['name' => $data['name'] ?? $foodItem->name, 'category' => $data['category'] ?? $foodItem->category, 'price' => $data['price'] ?? $foodItem->price, 'image_url' => array_key_exists('imageUrl', $data) ? $data['imageUrl'] : $foodItem->image_url, 'available' => $data['available'] ?? $foodItem->available]);

        return new FoodItemResource($foodItem->refresh());
    }

    public function destroy(FoodItem $foodItem)
    {
        if ($foodItem->orderItems()->exists()) {
            $foodItem->update(['available' => false]);

            return response()->json(['message' => 'Food item has order history and was marked unavailable.']);
        }
        $foodItem->delete();

        return response()->noContent();
    }
}
