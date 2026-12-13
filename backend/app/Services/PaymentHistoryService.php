<?php

namespace App\Services;

use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PaymentHistoryService
{
    public function query(User $user, array $filters): Builder
    {
        $prefix = fn (string $prefix, string $column) => DB::getDriverName() === 'mysql'
            ? "CONCAT('$prefix', $column)" : "'$prefix' || $column";
        $tuition = DB::table('invoice_payments as p')->join('invoices as i', 'i.id', '=', 'p.invoice_id')
            ->selectRaw($prefix('invoice-payment:', 'p.id')." AS id, 'invoice-payment' AS source, p.invoice_id, p.student_id, i.description, p.amount, p.paid_at, p.recorded_by, p.method, p.external_reference, NULL AS subscription_id, NULL AS plan_id, NULL AS plan_name");
        // Read original purchase rows; neither this query nor its resource posts money.
        $meals = DB::table('wallet_transactions as wt')
            ->join('wallets as w', 'w.id', '=', 'wt.wallet_id')
            ->join('meal_subscriptions as ms', function ($join): void {
                $join->on('ms.id', '=', 'wt.reference_id')->on('ms.student_id', '=', 'w.user_id')
                    ->where(fn ($q) => $q->whereNull('ms.wallet_transaction_id')->orWhereColumn('ms.wallet_transaction_id', 'wt.id'));
            })
            ->leftJoin('meal_plans as mp', 'mp.id', '=', 'ms.meal_plan_id')
            ->where('wt.type', WalletTransaction::TYPE_PURCHASE)
            ->whereIn('wt.reference_type', [WalletTransaction::REFERENCE_MEAL_SUBSCRIPTION, 'meal_plan_subscription'])
            ->selectRaw($prefix('meal-plan-wallet:', 'wt.id')." AS id, 'meal-plan-wallet' AS source, NULL AS invoice_id, ms.student_id, COALESCE(mp.name, 'Meal plan payment') AS description, wt.amount, wt.created_at AS paid_at, NULL AS recorded_by, 'wallet' AS method, wt.reference_id AS external_reference, ms.id AS subscription_id, ms.meal_plan_id AS plan_id, mp.name AS plan_name");

        return DB::query()->fromSub($tuition->unionAll($meals), 'history')
            ->when($user->role === 'student', fn ($q) => $q->where('student_id', $user->id))
            ->when($filters['studentId'] ?? null, fn ($q, $v) => $q->where('student_id', $v))
            ->when($filters['source'] ?? null, fn ($q, $v) => $q->where('source', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('paid_at', '>=', $v))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('paid_at', '<=', $v));
    }
}
