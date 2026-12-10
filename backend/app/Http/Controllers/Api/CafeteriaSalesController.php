<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FoodOrder;
use Illuminate\Http\Request;

class CafeteriaSalesController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['from' => ['sometimes', 'date'], 'to' => ['sometimes', 'date', 'after_or_equal:from']]);
        $orders = FoodOrder::query()->where('status', FoodOrder::STATUS_COMPLETED)->with('items.foodItem', 'student')
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('updated_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('updated_at', '<=', $v))->latest('updated_at')->paginate(50);

        return response()->json(['data' => $orders->through(fn (FoodOrder $order) => [
            'id' => (string) $order->id, 'studentId' => (string) $order->student_id, 'studentName' => $order->student->name,
            'totalAmount' => (float) $order->total_amount, 'completedAt' => $order->updated_at->toISOString(),
            'items' => $order->items->map(fn ($item) => ['foodItemId' => (string) $item->food_item_id, 'name' => $item->foodItem->name, 'quantity' => (int) $item->quantity, 'unitPrice' => (float) $item->unit_price]),
        ])]);
    }
}
