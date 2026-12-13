<?php

namespace App\Services;

use App\Exceptions\InsufficientWalletBalance;
use App\Models\FoodOrder;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class WalletService
{
    public function getOrCreate(User $student): Wallet
    {
        return Wallet::query()->firstOrCreate(
            ['user_id' => $student->id],
            ['balance' => '0.00'],
        );
    }

    /** @return array{wallet: Wallet, totalReceived: float, totalSpent: float, weeklySpent: float} */
    public function summary(User $student): array
    {
        $wallet = $this->getOrCreate($student);
        $query = $wallet->transactions();

        return [
            'wallet' => $wallet,
            'totalReceived' => (float) Money::decimal(Money::cents((string) (clone $query)->where('type', WalletTransaction::TYPE_TOP_UP)->sum('amount'))),
            'totalSpent' => (float) Money::decimal(Money::cents((string) (clone $query)->where('type', WalletTransaction::TYPE_PURCHASE)->sum('amount')) - Money::cents((string) (clone $query)->where('type', WalletTransaction::TYPE_REFUND)->sum('amount'))),
            'weeklySpent' => (float) Money::decimal(Money::cents((string) (clone $query)->where('type', WalletTransaction::TYPE_PURCHASE)->where('created_at', '>=', Carbon::now()->startOfWeek())->sum('amount')) - Money::cents((string) (clone $query)->where('type', WalletTransaction::TYPE_REFUND)->where('created_at', '>=', Carbon::now()->startOfWeek())->sum('amount'))),
        ];
    }

    /** @return array{transaction: WalletTransaction, replayed: bool} */
    public function topUp(User $student, string $amount, string $idempotencyKey): array
    {
        return DB::transaction(function () use ($student, $amount, $idempotencyKey): array {
            User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $wallet = Wallet::query()->firstOrCreate(['user_id' => $student->id], ['balance' => '0.00']);
            $wallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

            $existing = $wallet->transactions()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if (Money::cents($existing->amount) !== Money::cents($amount)) {
                    throw new \DomainException('This idempotency key was already used for a different amount.');
                }

                return ['transaction' => $existing, 'replayed' => true];
            }

            $balanceCents = Money::cents($wallet->balance) + Money::cents($amount);
            $wallet->update(['balance' => Money::decimal($balanceCents)]);

            $transaction = $wallet->transactions()->create([
                'type' => WalletTransaction::TYPE_TOP_UP,
                'amount' => Money::decimal(Money::cents($amount)),
                'description' => 'Demo wallet top-up',
                'idempotency_key' => $idempotencyKey,
            ]);

            return ['transaction' => $transaction, 'replayed' => false];
        }, attempts: 3);
    }

    public function debitForOrder(User $student, int $amountCents, string $orderId): Wallet
    {
        User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
        $wallet = Wallet::query()->firstOrCreate(['user_id' => $student->id], ['balance' => '0.00']);
        $wallet = Wallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();

        if (Money::cents($wallet->balance) < $amountCents) {
            throw new InsufficientWalletBalance;
        }

        $wallet->update([
            'balance' => Money::decimal(Money::cents($wallet->balance) - $amountCents),
        ]);
        $wallet->transactions()->create([
            'type' => WalletTransaction::TYPE_PURCHASE,
            'amount' => Money::decimal($amountCents),
            'description' => 'Cafeteria order '.$orderId,
            'reference_type' => 'food_order',
            'reference_id' => $orderId,
        ]);

        return $wallet;
    }

public function debitForMealPlan(
    User $student,
    int $amountCents,
    string $subscriptionId
): Wallet {
    if ($amountCents <= 0) {
        throw new \DomainException(
            'Meal plan price must be greater than zero.'
        );
    }

    return DB::transaction(function () use (
        $student,
        $amountCents,
        $subscriptionId
    ): Wallet {
        User::query()
            ->whereKey($student->id)
            ->lockForUpdate()
            ->firstOrFail();

        $wallet = Wallet::query()->firstOrCreate(
            ['user_id' => $student->id],
            ['balance' => '0.00']
        );

        $wallet = Wallet::query()
            ->whereKey($wallet->id)
            ->lockForUpdate()
            ->firstOrFail();

        // Prevent charging the same subscription twice.
        $existing = WalletTransaction::query()
            ->whereIn('reference_type', [WalletTransaction::REFERENCE_MEAL_SUBSCRIPTION, 'meal_plan_subscription'])
            ->where('reference_id', $subscriptionId)
            ->first();

        if ($existing) {
            if (
                $existing->wallet_id !== $wallet->id ||
                $existing->type !== WalletTransaction::TYPE_PURCHASE ||
                Money::cents($existing->amount) !== $amountCents
            ) {
                throw new \DomainException(
                    'This subscription already has a conflicting payment.'
                );
            }

            return $wallet;
        }

        if (Money::cents($wallet->balance) < $amountCents) {
            throw new InsufficientWalletBalance();
        }

        $wallet->update([
            'balance' => Money::decimal(
                Money::cents($wallet->balance) - $amountCents
            ),
        ]);

        $wallet->transactions()->create([
            'type' => WalletTransaction::TYPE_PURCHASE,
            'amount' => Money::decimal($amountCents),
            'description' => 'Meal plan subscription ' . $subscriptionId,
            'reference_type' => WalletTransaction::REFERENCE_MEAL_SUBSCRIPTION,
            'reference_id' => $subscriptionId,
        ]);

        return $wallet->fresh();
    }, attempts: 3);
}

    public function refundCancelledOrder(FoodOrder $order): void
    {
        $wallet = Wallet::query()->where('user_id', $order->student_id)->lockForUpdate()->firstOrFail();
        if ($wallet->transactions()->where('reference_type', 'food_order_refund')->where('reference_id', $order->id)->exists()) {
            return;
        }
        $amount = Money::cents($order->total_amount);
        $wallet->update(['balance' => Money::decimal(Money::cents($wallet->balance) + $amount)]);
        $wallet->transactions()->create(['type' => WalletTransaction::TYPE_REFUND, 'amount' => Money::decimal($amount), 'description' => 'Refund for cancelled order '.$order->id, 'reference_type' => 'food_order_refund', 'reference_id' => $order->id]);
    }
}
