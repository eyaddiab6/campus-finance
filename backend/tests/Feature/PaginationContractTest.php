<?php

namespace Tests\Feature;

use App\Models\FoodItem;
use App\Models\FoodOrder;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaginationContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_wallet_history_returns_flat_data_and_metadata_for_each_page(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $wallet = Wallet::query()->create(['user_id' => $student->id, 'balance' => '0.00']);
        $oldest = null;
        for ($i = 1; $i <= 26; $i++) {
            $transaction = WalletTransaction::query()->forceCreate([
                'wallet_id' => $wallet->id,
                'type' => 'purchase', 'amount' => '1.25', 'description' => 'Purchase '.$i,
                'created_at' => '2026-12-10 12:00:00',
            ]);
            $oldest ??= $transaction;
        }
        WalletTransaction::query()->forceCreate(['wallet_id' => $wallet->id, 'type' => 'refund', 'amount' => '2.00', 'description' => 'Different type', 'created_at' => '2026-12-10 12:00:00']);
        WalletTransaction::query()->forceCreate(['wallet_id' => $wallet->id, 'type' => 'purchase', 'amount' => '3.00', 'description' => 'Outside date range', 'created_at' => '2026-12-09 12:00:00']);
        $other = User::factory()->create(['role' => 'student']);
        $otherWallet = Wallet::query()->create(['user_id' => $other->id, 'balance' => '0.00']);
        WalletTransaction::query()->forceCreate([
            'wallet_id' => $otherWallet->id,
            'type' => 'purchase', 'amount' => '99.00', 'description' => 'Another student', 'created_at' => '2026-12-10 12:00:00',
        ]);

        $url = '/api/v1/wallet/transactions?type=purchase&from=2026-12-10&to=2026-12-10';
        $first = $this->actingAs($student)->getJson($url)->assertOk()
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 25)
            ->assertJsonPath('meta.total', 26)
            ->assertJsonPath('data.0.walletId', (string) $wallet->id)
            ->assertJsonPath('data.0.amount', 1.25)
            ->assertJsonPath('data.0.type', 'purchase')
            ->assertJsonStructure(['data' => [['id', 'walletId', 'type', 'amount', 'date', 'description']], 'links' => ['first', 'last', 'prev', 'next']]);
        $this->assertNotNull($first->json('links.next'));
        $this->assertStringContainsString('type=purchase', $first->json('links.next'));
        $this->assertStringContainsString('from=2026-12-10', $first->json('links.next'));

        $second = $this->getJson($url.'&page=2')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.total', 26)
            ->assertJsonPath('data.0.id', (string) $oldest->id);
        $this->assertNotContains($oldest->id, array_column($first->json('data'), 'id'));
        $this->assertNull($second->json('links.next'));
    }

    public function test_empty_wallet_history_keeps_the_same_pagination_contract(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        Wallet::query()->create(['user_id' => $student->id, 'balance' => '0.00']);
        $this->actingAs($student)->getJson('/api/v1/wallet/transactions')->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 1)
            ->assertJsonPath('meta.total', 0);
    }

    public function test_exact_top_up_keeps_the_existing_transaction_response_and_replay_behavior(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $wallet = Wallet::query()->create(['user_id' => $student->id, 'balance' => '0.00']);
        $payload = ['amount' => '12.34', 'idempotencyKey' => '00000000-0000-4000-8000-000000000001'];
        $this->actingAs($student)->postJson('/api/v1/wallet/top-ups', $payload)->assertCreated()
            ->assertJsonPath('data.transaction.walletId', (string) $wallet->id)
            ->assertJsonPath('data.transaction.type', 'top-up')
            ->assertJsonPath('data.transaction.amount', 12.34)
            ->assertJsonPath('data.replayed', false);
        $this->postJson('/api/v1/wallet/top-ups', $payload)->assertOk()
            ->assertJsonPath('data.replayed', true);
        $this->assertSame('12.34', $wallet->fresh()->balance);
        $this->assertSame(1, $wallet->transactions()->count());
    }

    public function test_cafeteria_sales_returns_completed_filtered_sales_with_flat_pagination(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $accountant = User::factory()->create(['role' => 'accounting']);
        $item = FoodItem::query()->create(['name' => 'Juice', 'category' => 'Drinks', 'price' => '40.00', 'available' => true]);
        for ($i = 1; $i <= 53; $i++) {
            $order = FoodOrder::query()->forceCreate([
                'id' => sprintf('00000000-0000-4000-8000-%012d', $i),
                'student_id' => $student->id, 'status' => $i === 52 ? 'pending' : 'completed',
                'total_amount' => '80.00', 'updated_at' => $i === 53 ? '2026-12-09 12:00:00' : '2026-12-10 12:00:00',
            ]);
            $order->items()->create(['food_item_id' => $item->id, 'quantity' => 2, 'unit_price' => '40.00']);
        }

        $url = '/api/v1/cafeteria/sales?from=2026-12-10&to=2026-12-10';
        $first = $this->actingAs($accountant)->getJson($url)->assertOk()
            ->assertJsonCount(50, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 50)
            ->assertJsonPath('meta.total', 51)
            ->assertJsonPath('data.0.studentId', (string) $student->id)
            ->assertJsonPath('data.0.studentName', $student->name)
            ->assertJsonPath('data.0.totalAmount', 80)
            ->assertJsonPath('data.0.items.0.name', 'Juice')
            ->assertJsonPath('data.0.items.0.quantity', 2)
            ->assertJsonPath('data.0.items.0.unitPrice', 40)
            ->assertJsonStructure(['data' => [['id', 'studentId', 'studentName', 'totalAmount', 'completedAt', 'items']], 'links' => ['first', 'last', 'prev', 'next']]);
        $this->assertNotNull($first->json('links.next'));
        $this->assertStringContainsString('from=2026-12-10', $first->json('links.next'));
        $this->getJson($url.'&page=2')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('data.0.id', '00000000-0000-4000-8000-000000000001')
            ->assertJsonPath('links.next', null);
    }

    #[DataProvider('forbiddenRoles')]
    public function test_financial_lists_reject_unauthorized_roles(string $path, string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user)->getJson($path)->assertForbidden();
    }

    public static function forbiddenRoles(): array
    {
        return [
            ['/api/v1/wallet/transactions', 'accounting'],
            ['/api/v1/wallet/transactions', 'cafeteria-staff'],
            ['/api/v1/cafeteria/sales', 'student'],
            ['/api/v1/cafeteria/sales', 'cafeteria-staff'],
        ];
    }

    public function test_sales_allows_admin_and_returns_an_empty_paginated_list(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->getJson('/api/v1/cafeteria/sales')->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    public function test_financial_lists_require_authentication(): void
    {
        $this->getJson('/api/v1/wallet/transactions')->assertUnauthorized();
        $this->getJson('/api/v1/cafeteria/sales')->assertUnauthorized();
    }
}
