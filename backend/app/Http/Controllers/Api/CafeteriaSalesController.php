<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CafeteriaSaleResource;
use App\Models\FoodOrder;
use Illuminate\Http\Request;

class CafeteriaSalesController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])]]);
        $orders = FoodOrder::query()->where('status', FoodOrder::STATUS_COMPLETED)->with('items.foodItem', 'student')
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('updated_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('updated_at', '<=', $v))->latest('updated_at')->orderByDesc('id')->paginate(50)->withQueryString();

        return CafeteriaSaleResource::collection($orders);
    }
}
