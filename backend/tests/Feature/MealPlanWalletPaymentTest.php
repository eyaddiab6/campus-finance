<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\MealPlan;
use App\Models\MealSubscription;
use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MealPlanWalletPaymentTest extends TestCase
{
    use RefreshDatabase;

    private function student(string $balance = '1000.00'): User
    {
        $student = User::factory()->create(['role' => 'student']);
        Wallet::query()->create(['user_id' => $student->id, 'balance' => $balance]);

        return $student;
    }

    private function plan(string $id = 'WEEKLY', string $price = '500.25'): MealPlan
    {
        return MealPlan::query()->create([
            'id' => $id, 'name' => 'Weekly Plan', 'price' => $price,
            'duration_days' => 7, 'meals_included' => 5, 'available' => true,
        ]);
    }

    public function test_subscription_pays_the_authoritative_price_once_without_an_invoice(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 12)->startOfDay());
        $student = $this->student();
        $plan = $this->plan();
        $key = (string) Str::uuid();
        $response = $this->actingAs($student)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', ['amount' => '0.01'], ['Idempotency-Key' => $key])
            ->assertCreated()
            ->assertJsonPath('data.invoiceId', null)
            ->assertJsonPath('data.invoice', null)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.startDate', '2026-12-12')
            ->assertJsonPath('data.endDate', '2026-12-18')
            ->assertJsonPath('data.payment.amount', 500.25)
            ->assertJsonPath('data.payment.method', 'wallet')
            ->assertJsonPath('data.payment.currency', 'EGP');

        $subscriptionId = $response->json('data.id');
        $wallet = $student->wallet()->firstOrFail();
        $this->assertSame('499.75', $wallet->balance);
        $this->assertDatabaseCount('meal_subscriptions', 1);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertDatabaseHas('meal_subscriptions', ['id' => $subscriptionId, 'student_id' => $student->id, 'idempotency_key' => $key, 'invoice_id' => null, 'paid_amount' => '500.25', 'wallet_transaction_id' => $response->json('data.payment.transactionId')]);
        $this->assertDatabaseHas('wallet_transactions', ['wallet_id' => $wallet->id, 'type' => 'purchase', 'amount' => '500.25', 'reference_type' => 'meal_subscription', 'reference_id' => $subscriptionId]);
        $this->getJson('/api/v1/wallet/transactions?type=purchase')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.amount', 500.25);
        $this->getJson('/api/v1/meal-subscriptions')->assertOk()->assertJsonPath('data.0.payment.transactionId', $response->json('data.payment.transactionId'));
    }

    public function test_insufficient_balance_rolls_back_all_payment_and_subscription_changes(): void
    {
        $student = $this->student('10.00');
        $plan = $this->plan();
        $this->actingAs($student)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonPath('code', 'INSUFFICIENT_WALLET_BALANCE');
        $this->assertSame('10.00', $student->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('meal_subscriptions', 0);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_missing_wallet_is_not_left_behind_after_a_failed_payment(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $plan = $this->plan();
        $this->actingAs($student)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertDatabaseCount('wallets', 0);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('meal_subscriptions', 0);
    }

    public function test_replaying_a_key_returns_the_original_receipt_even_after_price_or_availability_changes(): void
    {
        $student = $this->student();
        $plan = $this->plan();
        $key = (string) Str::uuid();
        $first = $this->actingAs($student)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => $key])->assertCreated();
        $plan->update(['price' => '900.00', 'available' => false]);
        $this->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => strtoupper($key)])
            ->assertOk()->assertJsonPath('data.id', $first->json('data.id'))
            ->assertJsonPath('data.payment.transactionId', $first->json('data.payment.transactionId'))
            ->assertJsonPath('data.payment.amount', 500.25);
        $this->assertSame('499.75', $student->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertDatabaseCount('meal_subscriptions', 1);
    }

    public function test_a_key_cannot_be_reused_for_a_different_plan(): void
    {
        $student = $this->student();
        $first = $this->plan();
        $second = $this->plan('MONTHLY');
        $key = (string) Str::uuid();
        $this->actingAs($student)->postJson('/api/v1/meal-plans/'.$first->id.'/subscribe', [], ['Idempotency-Key' => $key])->assertCreated();
        $this->postJson('/api/v1/meal-plans/'.$second->id.'/subscribe', [], ['Idempotency-Key' => $key])->assertConflict()
            ->assertJsonPath('message', 'This idempotency key was already used for a different meal plan.');
        $this->assertSame('499.75', $student->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_a_different_key_cannot_create_a_second_active_subscription(): void
    {
        $student = $this->student();
        $plan = $this->plan();
        $this->actingAs($student)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $this->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->assertSame('499.75', $student->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('meal_subscriptions', 1);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_unavailable_or_missing_plans_do_not_charge_the_wallet(): void
    {
        $student = $this->student();
        $plan = $this->plan();
        $plan->update(['available' => false]);
        $this->actingAs($student)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->postJson('/api/v1/meal-plans/UNKNOWN/subscribe', [], ['Idempotency-Key' => (string) Str::uuid()])->assertNotFound();
        $this->assertSame('1000.00', $student->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('meal_subscriptions', 0);
    }

    public function test_subscription_creation_failure_rolls_back_the_wallet_and_ledger(): void
    {
        $student = $this->student();
        $plan = $this->plan();
        $key = (string) Str::uuid();
        $event = 'eloquent.creating: '.MealSubscription::class;
        $observedDebit = false;
        Event::listen($event, function () use (&$observedDebit, $student): void {
            $observedDebit = $student->wallet()->firstOrFail()->balance === '499.75' && DB::table('wallet_transactions')->count() === 1;
            throw new \RuntimeException('Simulated subscription insert failure.');
        });
        $this->withoutExceptionHandling();
        try {
            $this->actingAs($student)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => $key]);
            $this->fail('Expected the simulated insert failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated subscription insert failure.', $exception->getMessage());
        } finally {
            Event::forget($event);
        }
        $this->assertTrue($observedDebit, 'Failure must happen after the real debit and ledger insertion.');
        $this->assertSame('1000.00', $student->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('meal_subscriptions', 0);
        $this->assertDatabaseCount('invoices', 0);
        $this->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => $key])->assertCreated();
    }

    public function test_expired_history_is_preserved_and_a_student_can_renew(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 12)->startOfDay());
        $student = $this->student();
        $plan = $this->plan();
        $legacy = MealSubscription::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'meal_plan_id' => $plan->id, 'invoice_id' => null, 'start_date' => '2026-12-01', 'end_date' => '2026-12-07', 'status' => 'active']);
        $this->actingAs($student)->getJson('/api/v1/meal-subscriptions')->assertOk()
            ->assertJsonPath('data.0.status', 'expired')->assertJsonPath('data.0.invoiceId', null)->assertJsonPath('data.0.payment', null);
        $this->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $this->assertDatabaseCount('meal_subscriptions', 2);
        $this->assertSame('active', $legacy->fresh()->status);
        $this->assertSame('499.75', $student->wallet()->firstOrFail()->balance);
    }

    public function test_cancellation_preserves_payment_and_replay_does_not_reactivate_or_charge_again(): void
    {
        $student = $this->student();
        $plan = $this->plan();
        $key = (string) Str::uuid();
        $first = $this->actingAs($student)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => $key])->assertCreated();
        $this->deleteJson('/api/v1/meal-subscriptions/'.$first->json('data.id'))->assertOk()->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.payment.transactionId', $first->json('data.payment.transactionId'));
        $this->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => $key])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame('499.75', $student->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_historical_invoice_and_tuition_records_are_not_rewritten(): void
    {
        $student = $this->student();
        $plan = $this->plan();
        $invoice = Invoice::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'type' => 'meal-plan', 'description' => 'Historical paid plan', 'amount' => '300.00', 'due_date' => '2026-01-01', 'status' => 'paid']);
        Invoice::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'type' => 'tuition', 'description' => 'Tuition', 'amount' => '45000.00', 'due_date' => '2026-12-20', 'status' => 'unpaid']);
        MealSubscription::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'meal_plan_id' => $plan->id, 'invoice_id' => $invoice->id, 'start_date' => '2026-01-01', 'end_date' => '2026-01-07', 'status' => 'expired']);
        $this->actingAs($student)->getJson('/api/v1/meal-subscriptions')->assertOk()->assertJsonPath('data.0.invoiceId', $invoice->id)->assertJsonPath('data.0.invoice.status', 'paid')->assertJsonPath('data.0.payment', null);
        $this->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $this->assertDatabaseCount('invoices', 2);
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->getJson('/api/v1/invoices')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_the_same_key_is_scoped_to_each_student(): void
    {
        $first = $this->student();
        $second = $this->student();
        $plan = $this->plan();
        $key = (string) Str::uuid();
        $this->actingAs($first)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => $key])->assertCreated();
        $this->actingAs($second)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => $key])->assertCreated();
        $this->assertSame('499.75', $first->wallet()->firstOrFail()->balance);
        $this->assertSame('499.75', $second->wallet()->firstOrFail()->balance);
        $this->getJson('/api/v1/meal-subscriptions')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.studentId', (string) $second->id);
    }

    #[DataProvider('invalidKeys')]
    public function test_subscription_requests_require_a_uuid_header(?string $key): void
    {
        $student = $this->student();
        $plan = $this->plan();
        $this->actingAs($student)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], $key === null ? [] : ['Idempotency-Key' => $key])->assertUnprocessable();
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('meal_subscriptions', 0);
    }

    public static function invalidKeys(): array
    {
        return [[null], ['not-a-uuid']];
    }

    public function test_wallet_summary_uses_exact_cents_for_net_spending(): void
    {
        $student = $this->student();
        $wallet = $student->wallet()->firstOrFail();
        $wallet->transactions()->create(['type' => 'purchase', 'amount' => '0.30', 'description' => 'Purchase']);
        $wallet->transactions()->create(['type' => 'refund', 'amount' => '0.20', 'description' => 'Refund']);
        $this->actingAs($student)->getJson('/api/v1/wallet')->assertOk()->assertJsonPath('data.spent', 0.1)->assertJsonPath('data.weeklySpent', 0.1);
    }

    public function test_existing_meal_plan_debit_helper_remains_idempotent_for_legacy_references(): void
    {
        $student = $this->student('499.75');
        $wallet = $student->wallet()->firstOrFail();
        $id = (string) Str::uuid();
        $wallet->transactions()->create(['type' => 'purchase', 'amount' => '500.25', 'description' => 'Legacy payment', 'reference_type' => 'meal_plan_subscription', 'reference_id' => $id]);
        app(WalletService::class)->debitForMealPlan($student, 50025, $id);
        $this->assertSame('499.75', $wallet->fresh()->balance);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_zero_price_or_invalid_duration_never_creates_a_payment(): void
    {
        $student = $this->student();
        $plan = $this->plan(price: '0.00');
        $this->actingAs($student)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $plan->update(['price' => '500.25', 'duration_days' => 0]);
        $this->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->assertSame('1000.00', $student->wallet()->firstOrFail()->balance);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('meal_subscriptions', 0);
    }

    public function test_meal_payments_require_a_student_session(): void
    {
        $plan = $this->plan();
        $headers = ['Idempotency-Key' => (string) Str::uuid()];
        $this->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], $headers)->assertUnauthorized();
        foreach (['accounting', 'admin', 'cafeteria-staff'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], $headers)->assertForbidden();
        }
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('meal_subscriptions', 0);
    }

    public function test_the_database_enforces_student_request_key_uniqueness(): void
    {
        $student = $this->student();
        $plan = $this->plan();
        $key = (string) Str::uuid();
        $this->actingAs($student)->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => $key])->assertCreated();
        $this->expectException(\Illuminate\Database\QueryException::class);
        MealSubscription::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'meal_plan_id' => $plan->id, 'invoice_id' => null, 'idempotency_key' => $key, 'start_date' => today(), 'end_date' => today(), 'status' => 'cancelled']);
    }

    public function test_the_end_date_is_inclusive_and_renewal_is_allowed_the_following_day(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 12)->startOfDay());
        $student = $this->student();
        $plan = $this->plan();
        MealSubscription::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'meal_plan_id' => $plan->id, 'start_date' => '2026-12-06', 'end_date' => '2026-12-12', 'status' => 'active']);
        $this->actingAs($student)->getJson('/api/v1/meal-subscriptions')->assertOk()->assertJsonPath('data.0.status', 'active');
        $this->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => (string) Str::uuid()])->assertConflict();
        $this->assertSame('1000.00', $student->wallet()->firstOrFail()->balance);
        $this->travelTo(now()->addDay());
        $this->getJson('/api/v1/meal-subscriptions')->assertOk()->assertJsonPath('data.0.status', 'expired');
        $this->postJson('/api/v1/meal-plans/'.$plan->id.'/subscribe', [], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $this->assertSame('499.75', $student->wallet()->firstOrFail()->balance);
    }

    public function test_the_additive_migration_keeps_existing_subscription_rows_intact(): void
    {
        $student = $this->student();
        $plan = $this->plan();
        $legacy = MealSubscription::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'meal_plan_id' => $plan->id, 'invoice_id' => null, 'start_date' => '2000-01-01', 'end_date' => '2000-01-07', 'status' => 'expired']);
        $migration = require database_path('migrations/2026_12_12_000001_add_wallet_payment_to_meal_subscriptions_table.php');
        $migration->down();
        $before = (array) DB::table('meal_subscriptions')->where('id', $legacy->id)->first();
        $migration->up();
        $after = (array) DB::table('meal_subscriptions')->where('id', $legacy->id)->first();
        foreach ($before as $key => $value) {
            $this->assertSame($value, $after[$key]);
        }
        $this->assertNull($after['idempotency_key']);
        $this->assertNull($after['wallet_transaction_id']);
        $this->assertNull($after['paid_amount']);
        $this->assertDatabaseCount('wallet_transactions', 0);
    }
}
