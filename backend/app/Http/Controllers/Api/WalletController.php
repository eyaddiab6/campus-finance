<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WalletController extends Controller
{
    public function show(Request $request, WalletService $wallets): JsonResponse
    {
        $summary = $wallets->summary($request->user());

        return response()->json(['data' => [
            'id' => (string) $summary['wallet']->id, 'studentId' => (string) $request->user()->id,
            'balance' => (float) $summary['wallet']->balance, 'spent' => $summary['totalSpent'],
            'received' => $summary['totalReceived'], 'weeklySpent' => $summary['weeklySpent'],
        ]]);
    }

    public function topUp(Request $request, WalletService $wallets): JsonResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:100000'], 'idempotencyKey' => ['nullable', 'uuid']]);
        $key = $data['idempotencyKey'] ?? (string) Str::uuid();
        try {
            $result = $wallets->topUp($request->user(), (string) $data['amount'], $key);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['data' => ['transaction' => $this->transaction($result['transaction']), 'replayed' => $result['replayed']]], $result['replayed'] ? 200 : 201);
    }

    public function transactions(Request $request): JsonResponse
    {
        $filters = $request->validate(['type' => ['sometimes', 'in:top-up,purchase,refund'], 'from' => ['sometimes', 'date'], 'to' => ['sometimes', 'date', 'after_or_equal:from']]);
        $wallet = app(WalletService::class)->getOrCreate($request->user());
        $query = $wallet->transactions()->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))->latest();

        return response()->json(['data' => $query->paginate(25)->through(fn ($t) => $this->transaction($t))]);
    }

    private function transaction(WalletTransaction $transaction): array
    {
        return ['id' => (string) $transaction->id, 'walletId' => (string) $transaction->wallet_id, 'type' => $transaction->type, 'amount' => (float) $transaction->amount, 'date' => $transaction->created_at->toISOString(), 'description' => $transaction->description];
    }
}
