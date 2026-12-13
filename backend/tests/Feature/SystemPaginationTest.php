<?php

namespace Tests\Feature;

use App\Models\FoodItem;
use App\Models\FoodOrder;
use App\Models\MealPlan;
use App\Models\MealSubscription;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SystemPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_keeps_filters_and_all_categories_across_pages(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        for ($i = 0; $i < 51; $i++) {
            FoodItem::query()->create(['name' => sprintf('Meal %03d', $i), 'category' => 'Meals', 'price' => '0.10', 'available' => true]);
        }
        FoodItem::query()->create(['name' => 'Juice', 'category' => 'Drinks', 'price' => '0.20', 'available' => true]);
        $this->actingAs($student)->getJson('/api/v1/food-items?category=Meals&search=Meal')->assertOk()->assertJsonCount(50, 'data')->assertJsonPath('meta.total', 51)->assertJsonPath('meta.categories', ['Drinks', 'Meals']);
        $page = $this->getJson('/api/v1/food-items?category=Meals&search=Meal&page=2')->assertOk()->assertJsonCount(1, 'data');
        $this->assertStringContainsString('category=Meals', $page->json('links.prev'));
        $this->getJson('/api/v1/food-items?page=0')->assertUnprocessable();
    }

    public function test_order_filters_and_summary_cover_every_matching_page_and_preserve_ownership(): void
    {
        $student = User::factory()->create(['role' => 'student', 'name' => 'Target Student']);
        $other = User::factory()->create(['role' => 'student']);
        for ($i = 0; $i < 31; $i++) {
            FoodOrder::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'status' => 'completed', 'total_amount' => '0.10']);
        }
        FoodOrder::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'status' => 'pending', 'total_amount' => '9.00']);
        FoodOrder::query()->create(['id' => (string) Str::uuid(), 'student_id' => $other->id, 'status' => 'completed', 'total_amount' => '99.00']);
        $page = $this->actingAs($student)->getJson('/api/v1/orders?status=completed')->assertOk()->assertJsonCount(30, 'data')->assertJsonPath('meta.total', 31);
        $this->assertStringContainsString('status=completed', $page->json('links.next'));
        $this->getJson('/api/v1/orders/summary?status=completed')->assertOk()->assertJsonPath('data.totalOrders', 31)->assertJsonPath('data.pendingOrders', 0)->assertJsonPath('data.completedRevenue', 3.1);
        $this->getJson('/api/v1/orders?status=completed&page=2')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/orders?status=bogus')->assertUnprocessable();
        $staff = User::factory()->create(['role' => 'cafeteria-staff']);
        $this->actingAs($staff)->getJson('/api/v1/orders/summary?search=Target&status=completed')->assertOk()->assertJsonPath('data.totalOrders', 31)->assertJsonPath('data.completedRevenue', 3.1);
        $accountant = User::factory()->create(['role' => 'accounting']);
        $this->actingAs($accountant)->getJson('/api/v1/orders/summary')->assertForbidden();
    }

    public function test_subscription_current_record_is_independent_of_history_page(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $plan = MealPlan::query()->create(['id' => 'PLAN-TEST', 'name' => 'Test Plan', 'price' => '1.00', 'duration_days' => 7, 'meals_included' => 5, 'available' => true]);
        $active = MealSubscription::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'meal_plan_id' => $plan->id, 'start_date' => today()->toDateString(), 'end_date' => today()->addDays(6)->toDateString(), 'status' => 'active']);
        for ($i = 0; $i < 26; $i++) {
            MealSubscription::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'meal_plan_id' => $plan->id, 'start_date' => '2020-01-01', 'end_date' => '2020-01-07', 'status' => 'cancelled']);
        }
        $this->actingAs($student)->getJson('/api/v1/meal-subscriptions?page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 27)->assertJsonPath('currentSubscription.id', $active->id);
        $this->getJson('/api/v1/meal-subscriptions?page=0')->assertUnprocessable();
    }

    public function test_to_only_date_filters_work_consistently_for_wallet_and_sales(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $wallet = Wallet::query()->create(['user_id' => $student->id, 'balance' => '1.00']);
        WalletTransaction::query()->create(['wallet_id' => $wallet->id, 'type' => 'top-up', 'amount' => '1.00', 'description' => 'Test funding']);
        $this->actingAs($student)->getJson('/api/v1/wallet/transactions?to='.today()->toDateString())->assertOk()->assertJsonPath('meta.total', 1);
        $accountant = User::factory()->create(['role' => 'accounting']);
        $this->actingAs($accountant)->getJson('/api/v1/cafeteria/sales?to='.today()->toDateString())->assertOk();
        $this->actingAs($student)->getJson('/api/v1/wallet/transactions?page=0')->assertUnprocessable();
    }

    public function test_cart_total_uses_exact_cents_for_checkout_preview(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $one = FoodItem::query()->create(['name' => 'One', 'category' => 'Meals', 'price' => '0.10', 'available' => true]);
        $two = FoodItem::query()->create(['name' => 'Two', 'category' => 'Meals', 'price' => '0.20', 'available' => true]);
        $this->withHeaders(['Origin' => 'http://localhost:4200', 'Referer' => 'http://localhost:4200/'])->actingAs($student)->postJson('/api/v1/cart/items/'.$one->id, ['quantity' => 1])->assertOk();
        $this->postJson('/api/v1/cart/items/'.$two->id, ['quantity' => 1])->assertOk()->assertJsonPath('data.total', 0.3);
    }

    public function test_uuid_case_is_the_same_top_up_request_on_every_database(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $key = 'abcdefab-abcd-4abc-8abc-abcdefabcdef';
        $this->actingAs($student)->postJson('/api/v1/wallet/top-ups', ['amount' => '1.00', 'idempotencyKey' => $key])->assertCreated();
        $this->postJson('/api/v1/wallet/top-ups', ['amount' => '1.00', 'idempotencyKey' => strtoupper($key)])->assertOk()->assertJsonPath('data.replayed', true);
        $this->getJson('/api/v1/wallet')->assertOk()->assertJsonPath('data.balance', 1);
    }

    public function test_uuid_case_is_the_same_checkout_request_on_every_database(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        Wallet::query()->create(['user_id' => $student->id, 'balance' => '10.00']);
        $food = FoodItem::query()->create(['name' => 'Meal', 'category' => 'Meals', 'price' => '1.00', 'available' => true]);
        $key = 'abcdefab-abcd-4abc-8abc-abcdefabcdef';
        $this->withHeaders(['Origin' => 'http://localhost:4200', 'Referer' => 'http://localhost:4200/'])->actingAs($student)->withSession(['cart.user.'.$student->id => [(string) $food->id => 1]])->postJson('/api/v1/orders/checkout', [], ['Idempotency-Key' => $key])->assertCreated();
        $this->postJson('/api/v1/orders/checkout', [], ['Idempotency-Key' => strtoupper($key)])->assertOk();
        $this->assertDatabaseCount('food_orders',1);
    }
}
