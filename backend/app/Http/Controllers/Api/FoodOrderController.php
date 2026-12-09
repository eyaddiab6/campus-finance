<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FoodOrder;
use App\Models\FinancialRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FoodOrderController extends Controller
{
    public function index()
    {
        return response()->json(
            FoodOrder::orderByDesc('created_at')->get()
        );
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'student_id' => ['required', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.food_item_id' => ['required', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $total = collect($validated['items'])->sum(
            fn ($item) => $item['quantity'] * $item['unit_price']
        );

        $order = FoodOrder::create([
            'student_id' => $validated['student_id'],
            'items' => $validated['items'],
            'total_amount' => $total,
            'status' => 'pending',
        ]);

        return response()->json([
            'message' => 'Order placed successfully.',
            'order' => $order,
        ], 201);
    }

    public function show(FoodOrder $foodOrder)
    {
        return response()->json($foodOrder);
    }

    public function updateStatus(Request $request, FoodOrder $foodOrder)
    {
        $validated = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    'pending',
                    'preparing',
                    'ready',
                    'completed',
                    'cancelled',
                ]),
            ],
        ]);

        $newStatus = $validated['status'];
        $oldStatus = $foodOrder->status;

        if (in_array($oldStatus, ['completed', 'cancelled'], true)) {
            return response()->json([
                'message' => 'This order is already finished and cannot be changed.',
            ], 422);
        }

        $allowedTransitions = [
            'pending' => ['preparing', 'cancelled'],
            'preparing' => ['ready', 'cancelled'],
            'ready' => ['completed', 'cancelled'],
        ];

        if (!in_array($newStatus, $allowedTransitions[$oldStatus] ?? [], true)) {
            return response()->json([
                'message' => 'That status change is not allowed.',
            ], 422);
        }

        $order = DB::transaction(function () use ($foodOrder, $newStatus) {
            $foodOrder->update(['status' => $newStatus]);

            // Add cafeteria sales income only once, when an order is completed.
            if ($newStatus === 'completed') {
                FinancialRecord::create([
                    'department' => 'Cafeteria',
                    'type' => 'income',
                    'category' => 'Food Sales',
                    'description' => 'Completed cafeteria order #' . $foodOrder->id,
                    'amount' => $foodOrder->total_amount,
                    'transaction_date' => now()->toDateString(),
                ]);
            }

            return $foodOrder->fresh();
        });

        return response()->json([
            'message' => 'Order status updated successfully.',
            'order' => $order,
        ]);
    }
}
