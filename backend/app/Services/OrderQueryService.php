<?php

namespace App\Services;

use App\Models\FoodOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class OrderQueryService
{
    public function query(User $user, array $filters): Builder
    {
        return FoodOrder::query()->when($user->role === 'student', fn ($q) => $q->where('student_id', $user->id))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('id', 'like', '%'.$v.'%')->orWhere('student_id', 'like', '%'.$v.'%')->orWhereHas('student', fn ($q) => $q->where('name', 'like', '%'.$v.'%'))))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v));
    }

    public function summary(User $user, array $filters): array
    {
        $total = $pending = $active = $revenue = 0;
        foreach ($this->query($user, $filters)->select(['id', 'status', 'total_amount'])->cursor() as $order) {
            $total++;
            if ($order->status === 'pending') {
                $pending++;
            }
            if (in_array($order->status, ['preparing', 'ready'], true)) {
                $active++;
            }
            if ($order->status === 'completed') {
                $revenue += Money::cents($order->total_amount);
            }
        }

        return ['totalOrders' => $total, 'pendingOrders' => $pending, 'activeOrders' => $active, 'completedRevenue' => (float) Money::decimal($revenue)];
    }
}
