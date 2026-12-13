<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\WalletTransactionResource;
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
        $key = strtolower($data['idempotencyKey'] ?? (string) Str::uuid());
        try {
            $result = $wallets->topUp($request->user(), (string) $data['amount'], $key);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['data' => ['transaction' => $this->transaction($result['transaction']), 'replayed' => $result['replayed']]], $result['replayed'] ? 200 : 201);
    }

    public function transactions(Request $request): JsonResponse
    {
        $filters = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'type' => ['sometimes', 'in:top-up,purchase,refund'], 'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])]]);
        $wallet = app(WalletService::class)->getOrCreate($request->user());
        $query = $wallet->transactions()->when($filters['type'] ?? null, fn ($q, $v) => $q->where('type', $v))->when($filters['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))->when($filters['to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))->latest();

        return WalletTransactionResource::collection(
            $query->orderByDesc('id')->paginate(25)->withQueryString(),
        )->response();
    }

    private function transaction(WalletTransaction $transaction): array
    {
        return (new WalletTransactionResource($transaction))->resolve();
    }
}
