<?php

namespace Tests\Feature;

use App\Exceptions\InsufficientWalletBalance;
use App\Models\FoodItem;
use App\Models\MealPlan;
use App\Models\User;
use App\Models\Wallet;
use App\Services\MealPlanService;
use App\Services\OrderService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class YassinFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function student(): User
    {
        $user = User::factory()->create(['role' => 'student']);
        Wallet::query()->create(['user_id' => $user->id, 'balance' => '1000.00']);

        return $user;
    }

    public function test_top_up_is_idempotent_and_updates_wallet_once(): void
    {
        $student = $this->student();
        $service = app(WalletService::class);
        $first = $service->topUp($student, '100.00', 'top-up-test-key');
        $replay = $service->topUp($student, '100.00', 'top-up-test-key');
        $this->assertFalse($first['replayed']);
        $this->assertTrue($replay['replayed']);
        $this->assertSame('1100.00', $student->wallet()->firstOrFail()->balance);
        $this->assertCount(1, $student->wallet()->firstOrFail()->transactions);
    }

    public function test_checkout_deducts_current_catalog_price_and_creates_shared_order(): void
    {
        $student = $this->student();
        $item = FoodItem::query()->create(['name' => 'Sandwich', 'category' => 'Meals', 'price' => '85.00', 'available' => true]);
        $result = app(OrderService::class)->checkout($student, [(string) $item->id => 2], 'checkout-test-key');
        $this->assertSame('pending', $result['order']->status);
        $this->assertSame('170.00', $result['order']->total_amount);
        $this->assertSame('830.00', $student->wallet()->firstOrFail()->balance);
        $this->assertDatabaseHas('food_order_items', ['food_order_id' => $result['order']->id, 'food_item_id' => $item->id, 'quantity' => 2, 'unit_price' => '85.00']);
    }

    public function test_checkout_api_replay_does_not_charge_twice(): void
    {
        $student = $this->student();
        $item = FoodItem::query()->create(['name' => 'Sandwich', 'category' => 'Meals', 'price' => '85.00', 'available' => true]);
        $key = (string) Str::uuid();
        $this->withHeaders(['Origin' => 'http://localhost:4200', 'Referer' => 'http://localhost:4200/'])->actingAs($student)->withSession(['cart.user.'.$student->id => [(string) $item->id => 1]])
            ->postJson('/api/v1/orders/checkout', [], ['Idempotency-Key' => $key])->assertCreated();
        $this->postJson('/api/v1/orders/checkout', [], ['Idempotency-Key' => $key])->assertOk();
        $this->assertSame('915.00', $student->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('food_orders', 1);
    }

    public function test_wallet_and_food_routes_require_a_student_session(): void
    {
        $this->getJson('/api/v1/wallet')->assertUnauthorized();
        $this->postJson('/api/v1/orders/checkout', [], ['Idempotency-Key' => (string) Str::uuid()])->assertUnauthorized();
    }

    public function test_checkout_rejects_insufficient_balance_without_creating_order(): void
    {
        $student = $this->student();
        $student->wallet()->update(['balance' => '10.00']);
        $item = FoodItem::query()->create(['name' => 'Sandwich', 'category' => 'Meals', 'price' => '85.00', 'available' => true]);
        try {
            app(OrderService::class)->checkout($student, [(string) $item->id => 1], 'insufficient-test-key');
            $this->fail('Expected low balance to fail.');
        } catch (InsufficientWalletBalance) {
            $this->assertDatabaseCount('food_orders', 0);
        }
        $this->assertSame('10.00', $student->wallet()->firstOrFail()->balance);
    }

    public function test_meal_plan_subscription_creates_one_wallet_payment_and_cannot_duplicate(): void
    {
        $student = $this->student();
        $plan = MealPlan::query()->create(['id' => 'PLAN-A', 'name' => 'Weekly', 'price' => '500.00', 'duration_days' => 7, 'meals_included' => 5, 'available' => true]);
        $subscription = app(MealPlanService::class)->subscribe($student, $plan->id, (string) Str::uuid())['subscription'];
        $this->assertDatabaseCount('invoices', 0);
        $this->assertNull($subscription->invoice_id);
        $this->assertSame('500.00', $student->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->expectException(\DomainException::class);
        app(MealPlanService::class)->subscribe($student, $plan->id, (string) Str::uuid());
    }

    public function test_cafeteria_staff_cancellation_refunds_wallet_once(): void
    {
        $student = $this->student();
        $item = FoodItem::query()->create(['name' => 'Sandwich', 'category' => 'Meals', 'price' => '85.00', 'available' => true]);
        $order = app(OrderService::class)->checkout($student, [(string) $item->id => 1], 'cancel-test-key')['order'];
        $staff = User::factory()->create(['role' => 'cafeteria-staff']);
        $this->actingAs($staff)->patchJson('/api/v1/orders/'.$order->id.'/status', ['status' => 'cancelled'])->assertOk();
        $this->assertSame('1000.00', $student->wallet()->firstOrFail()->balance);
        $this->assertDatabaseHas('wallet_transactions', ['reference_type' => 'food_order_refund', 'reference_id' => $order->id, 'type' => 'refund']);
    }

    public function test_student_order_list_is_scoped_to_that_student(): void
    {
        $student = $this->student();
        $other = $this->student();
        $item = FoodItem::query()->create(['name' => 'Sandwich', 'category' => 'Meals', 'price' => '85.00', 'available' => true]);
        $own = app(OrderService::class)->checkout($student, [(string) $item->id => 1], 'own-order-key')['order'];
        app(OrderService::class)->checkout($other, [(string) $item->id => 1], 'other-order-key');
        $response = $this->actingAs($student)->getJson('/api/v1/orders')->assertOk();
        $this->assertCount(1,$response->json('data'));
        $this->assertSame($own->id,$response->json('data.0.id'));
    }
}
