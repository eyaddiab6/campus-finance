<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\MealPlan;
use App\Models\MealSubscription;
use App\Models\User;
use App\Models\Wallet;
use App\Services\MealPlanService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentFinanceTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role = 'accounting'): User
    {
        $actor = User::factory()->create(['role' => $role]);
        $this->actingAs($actor);

        return $actor;
    }

    private function invoice(User $student, array $extra = []): Invoice
    {
        return Invoice::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'type' => 'tuition',
            'description' => 'Semester tuition', 'amount' => '1000.25', 'due_date' => '2026-12-20', 'status' => 'unpaid', ...$extra]);
    }

    private function payment(Invoice $invoice, ?string $key = null, array $extra = [])
    {
        return $this->postJson('/api/v1/invoices/'.$invoice->id.'/payments', ['method' => 'demo-manual', 'reference' => null, ...$extra], ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    public function test_accounting_can_create_with_real_student_ids_and_replay_without_a_duplicate(): void
    {
        $actor = $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $key = (string) Str::uuid();
        $body = ['studentId' => (string) $student->id, 'type' => 'tuition', 'description' => 'Semester tuition', 'amount' => '1000.25', 'dueDate' => '2026-12-20'];
        $response = $this->postJson('/api/v1/invoices', $body, ['Idempotency-Key' => $key])->assertCreated()
            ->assertJsonPath('data.studentId', (string) $student->id)->assertJsonPath('data.status', 'unpaid');
        $this->postJson('/api/v1/invoices', $body, ['Idempotency-Key' => strtoupper($key)])->assertOk()->assertJsonPath('data.id', $response->json('data.id'));
        $this->postJson('/api/v1/invoices', [...$body, 'amount' => '1000.26'], ['Idempotency-Key' => $key])->assertConflict();
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseHas('invoices', ['created_by' => $actor->id]);
    }

    public function test_students_are_scoped_in_list_detail_summary_and_history(): void
    {
        $student = $this->actor('student');
        $other = User::factory()->create(['role' => 'student']);
        $own = $this->invoice($student);
        $foreign = $this->invoice($other);
        $this->getJson('/api/v1/invoices')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $own->id);
        $this->getJson('/api/v1/invoices/'.$own->id)->assertOk();
        $this->getJson('/api/v1/invoices/'.$foreign->id)->assertForbidden();
        $this->getJson('/api/v1/invoices?studentId='.$other->id)->assertForbidden();
        $this->getJson('/api/v1/invoices/summary')->assertOk()->assertJsonPath('data.totalAmount', 1000.25);
        $this->getJson('/api/v1/payments?studentId='.$other->id)->assertForbidden();
        $this->postJson('/api/v1/invoices', [])->assertForbidden();
        $this->patchJson('/api/v1/invoices/'.$own->id, ['amount' => '1.00'])->assertForbidden();
        $this->postJson('/api/v1/invoices/'.$own->id.'/cancel')->assertForbidden();
        $this->payment($own)->assertForbidden();
    }

    public function test_unpaid_updates_and_cancellation_are_preserved_and_paid_records_are_immutable(): void
    {
        $this->actor('admin');
        $student = User::factory()->create(['role' => 'student']);
        $invoice = $this->invoice($student);
        $this->patchJson('/api/v1/invoices/'.$invoice->id, ['description' => 'Updated tuition', 'amount' => '0.30', 'dueDate' => '2026-12-25'])->assertOk()->assertJsonPath('data.amount', 0.3);
        $this->postJson('/api/v1/invoices/'.$invoice->id.'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->payment($invoice)->assertConflict();
        $this->patchJson('/api/v1/invoices/'.$invoice->id, ['amount' => '1.00'])->assertConflict();
        $paid = $this->invoice($student);
        $this->payment($paid)->assertCreated();
        $this->patchJson('/api/v1/invoices/'.$paid->id, ['amount' => '1.00'])->assertConflict();
        $this->postJson('/api/v1/invoices/'.$paid->id.'/cancel')->assertConflict();
        $this->deleteJson('/api/v1/invoices/'.$paid->id)->assertStatus(405);
        $this->assertDatabaseCount('invoices', 2);
    }

    public function test_payment_is_authoritative_atomic_and_does_not_touch_the_wallet_or_budget(): void
    {
        $actor = $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $wallet = Wallet::query()->create(['user_id' => $student->id, 'balance' => '100.00']);
        $invoice = $this->invoice($student);
        $this->payment($invoice, extra: ['amount' => '0.01', 'recordedBy' => 'fake-user'])->assertCreated()
            ->assertJsonPath('data.amount', 1000.25)->assertJsonPath('data.recordedBy', (string) $actor->id)
            ->assertJsonPath('data.invoiceId', $invoice->id)->assertJsonPath('data.method', 'demo-manual');
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('100.00', $wallet->fresh()->balance);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('financial_records', 0);
        $this->assertDatabaseCount('invoice_payments', 1);
    }

    public function test_payment_replay_returns_the_original_and_changed_keys_cannot_pay_again(): void
    {
        $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $invoice = $this->invoice($student);
        $key = (string) Str::uuid();
        $first = $this->payment($invoice, $key)->assertCreated()->json('data');
        $this->payment($invoice, strtoupper($key))->assertOk()->assertJsonPath('data.id', $first['id'])->assertJsonPath('data.paidAt', $first['paidAt']);
        $this->payment($invoice)->assertConflict();
        $other = $this->invoice($student);
        $this->payment($other, $key)->assertConflict();
        $this->payment($invoice, $key, ['reference' => 'changed'])->assertConflict();
        $this->assertDatabaseCount('invoice_payments', 1);
        $this->assertSame('unpaid', $other->fresh()->status);
    }

    public function test_history_is_paginated_scoped_and_filterable_with_real_receipts(): void
    {
        $actor = $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $other = User::factory()->create(['role' => 'student']);
        $invoice = $this->invoice($student);
        $this->payment($invoice, extra: ['method' => 'bank-transfer', 'reference' => 'BANK-001'])->assertCreated();
        $this->payment($this->invoice($other))->assertCreated();
        $url = '/api/v1/payments?studentId='.$student->id.'&from='.today()->toDateString().'&to='.today()->toDateString();
        $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.source', 'invoice-payment')
            ->assertJsonPath('data.0.invoiceId', $invoice->id)->assertJsonPath('data.0.reference', 'BANK-001')->assertJsonPath('data.0.recordedBy', (string) $actor->id);
        $this->actingAs($student)->getJson('/api/v1/payments')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/payments?to=2020-01-01')->assertOk()->assertJsonPath('data', []);
    }

    public function test_meal_plan_history_reads_existing_wallet_receipts_without_any_new_financial_write(): void
    {
        $student = $this->actor('student');
        $wallet = Wallet::query()->create(['user_id' => $student->id, 'balance' => '1000.00']);
        $plan = MealPlan::query()->create(['id' => 'PH4-PLAN', 'name' => 'Weekly', 'price' => '500.25', 'duration_days' => 7, 'meals_included' => 5, 'available' => true]);
        $subscription = app(MealPlanService::class)->subscribe($student, $plan->id, (string) Str::uuid())['subscription'];
        $wallet->transactions()->create(['type' => 'top-up', 'amount' => '12.00', 'description' => 'Not a purchase']);
        $wallet->transactions()->create(['type' => 'purchase', 'amount' => '4.00', 'description' => 'Food order', 'reference_type' => 'food_order', 'reference_id' => (string) Str::uuid()]);
        for ($i = 0; $i < 2; $i++) {
            $this->getJson('/api/v1/payments')->assertOk()->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.source', 'meal-plan-wallet')->assertJsonPath('data.0.subscriptionId', $subscription->id)
                ->assertJsonPath('data.0.planName', 'Weekly')->assertJsonPath('data.0.invoiceId', null)
                ->assertJsonPath('data.0.amount', 500.25)->assertJsonPath('data.0.method', 'wallet');
        }
        $this->assertSame('499.75', $wallet->fresh()->balance);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_payments', 0);
        $this->assertDatabaseCount('wallet_transactions', 3);
    }

    public function test_historical_sources_and_legacy_paid_invoices_cannot_be_rewritten_or_fabricated(): void
    {
        $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $legacy = $this->invoice($student, ['status' => 'paid']);
        $linked = $this->invoice($student, ['source_type' => 'external-import', 'source_id' => 'legacy-1']);
        foreach ([$legacy, $linked] as $invoice) {
            $this->payment($invoice)->assertConflict();
            $this->patchJson('/api/v1/invoices/'.$invoice->id, ['amount' => '1.00'])->assertConflict();
            $this->postJson('/api/v1/invoices/'.$invoice->id.'/cancel')->assertConflict();
        }
        $this->getJson('/api/v1/invoices/'.$legacy->id)->assertOk()->assertJsonPath('data.legacyPaid', true)->assertJsonPath('data.payment', null);
        $this->getJson('/api/v1/payments')->assertOk()->assertJsonPath('data', []);
        $this->assertDatabaseCount('invoice_payments', 0);
    }

    public function test_pagination_filters_and_summary_cover_all_records_and_exclude_cancelled_amounts(): void
    {
        $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        for ($i = 0; $i < 26; $i++) {
            $this->invoice($student, ['amount' => '0.10']);
        }
        $this->invoice($student, ['status' => 'paid', 'amount' => '0.20']);
        $this->invoice($student, ['status' => 'cancelled', 'amount' => '99.00']);
        $this->getJson('/api/v1/invoices?status=unpaid&type=tuition&studentId='.$student->id)->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.total', 26);
        $this->getJson('/api/v1/invoices?status=unpaid&page=2')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/invoices/summary')->assertOk()->assertJsonPath('data.totalAmount', 2.8)
            ->assertJsonPath('data.paidAmount', 0.2)->assertJsonPath('data.unpaidAmount', 2.6)->assertJsonPath('data.cancelledAmount', 99);
        $this->getJson('/api/v1/invoices?status=cancelled')->assertOk()->assertJsonPath('data.0.status', 'cancelled');
        $this->getJson('/api/v1/invoices?search=NoSuchInvoice')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/invoices?status=bad')->assertUnprocessable();
    }

    public function test_student_lookup_is_minimal_scoped_and_only_available_to_financial_staff(): void
    {
        $this->actor();
        $student = User::factory()->create(['role' => 'student', 'name' => 'Lookup Student']);
        User::factory()->create(['role' => 'admin', 'name' => 'Lookup Admin']);
        $this->getJson('/api/v1/students?search=Lookup')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', (string) $student->id)->assertJsonMissingPath('data.0.email')->assertJsonMissingPath('data.0.password');
        $this->actingAs($student)->getJson('/api/v1/students')->assertForbidden();
    }

    public function test_invalid_financial_input_keys_and_student_roles_are_rejected(): void
    {
        $actor = $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $body = ['studentId' => $student->id, 'type' => 'tuition', 'description' => 'Tuition', 'amount' => '0.001', 'dueDate' => '2026-02-30'];
        $this->postJson('/api/v1/invoices', $body, ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
        $this->postJson('/api/v1/invoices', [...$body, 'amount' => '1.00', 'dueDate' => '2026-12-20'])->assertUnprocessable();
        $this->postJson('/api/v1/invoices', [...$body, 'studentId' => $actor->id, 'amount' => '1.00', 'dueDate' => '2026-12-20'], ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
        $invoice = $this->invoice($student);
        $this->postJson('/api/v1/invoices/'.$invoice->id.'/payments', [])->assertUnprocessable();
        $this->payment($invoice, extra: ['method' => 'crypto'])->assertUnprocessable();
        $this->assertDatabaseCount('invoice_payments', 0);
    }

    public function test_payment_failure_after_ledger_creation_rolls_back_both_records(): void
    {
        $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $invoice = $this->invoice($student);
        Invoice::updating(function ($model): void {
            if ($model->status === 'paid') {
                $this->assertSame(1, DB::table('invoice_payments')->count());
                throw new \RuntimeException('Injected status persistence failure');
            }
        });
        try {
            $this->payment($invoice)->assertStatus(500);
            $this->assertSame('unpaid', $invoice->fresh()->status);
            $this->assertDatabaseCount('invoice_payments', 0);
        } finally {
            Invoice::flushEventListeners();
        }
    }

    public static function restrictedRoles(): array
    {
        return [['cafeteria-staff'], [null]];
    }

    public function test_reusing_an_external_reference_cannot_pay_another_invoice(): void
    {
        $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $first = $this->invoice($student);
        $second = $this->invoice($student);
        $this->payment($first, extra: ['method' => 'bank-transfer', 'reference' => 'UNIQUE-BANK-REF'])->assertCreated();
        $this->payment($second, extra: ['method' => 'bank-transfer', 'reference' => 'UNIQUE-BANK-REF'])->assertConflict();
        $this->assertSame('unpaid', $second->fresh()->status);
        $this->assertDatabaseCount('invoice_payments', 1);
    }

    public function test_invoice_creation_replay_keeps_identity_after_a_later_valid_edit(): void
    {
        $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $key = (string) Str::uuid();
        $body = ['studentId' => (string) $student->id, 'type' => 'tuition', 'description' => 'Original tuition', 'amount' => '100.25', 'dueDate' => '2026-12-20'];
        $id = $this->postJson('/api/v1/invoices', $body, ['Idempotency-Key' => $key])->assertCreated()->json('data.id');
        $this->patchJson('/api/v1/invoices/'.$id, ['amount' => '200.25'])->assertOk();
        $this->postJson('/api/v1/invoices', $body, ['Idempotency-Key' => $key])->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.amount', 200.25);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_database_constraints_prevent_a_second_payment_even_if_service_checks_are_bypassed(): void
    {
        $actor = $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $invoice = $this->invoice($student);
        $this->payment($invoice)->assertCreated();
        $row = get_object_vars(DB::table('invoice_payments')->sole());
        $this->expectException(QueryException::class);
        DB::table('invoice_payments')->insert([...$row, 'id' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid()]);
    }

    public function test_another_actor_cannot_pay_a_paid_invoice_using_the_same_or_another_key(): void
    {
        $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $invoice = $this->invoice($student);
        $key = (string) Str::uuid();
        $this->payment($invoice, $key)->assertCreated();
        $this->actor('admin');
        $this->payment($invoice, $key)->assertConflict();
        $this->assertDatabaseCount('invoice_payments', 1);
    }

    public function test_subscription_links_protect_even_an_invoice_without_source_metadata(): void
    {
        $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $invoice = $this->invoice($student);
        $plan = MealPlan::query()->create(['id' => 'LEGACY-LINK', 'name' => 'Legacy', 'price' => '10.00', 'duration_days' => 7, 'meals_included' => 5, 'available' => false]);
        MealSubscription::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'meal_plan_id' => $plan->id, 'invoice_id' => $invoice->id, 'status' => 'expired', 'start_date' => '2020-01-01', 'end_date' => '2020-01-07']);
        $this->getJson('/api/v1/invoices/'.$invoice->id)->assertOk()->assertJsonPath('data.protected', true);
        $this->payment($invoice)->assertConflict();
        $this->patchJson('/api/v1/invoices/'.$invoice->id, ['description' => 'Rewritten'])->assertConflict();
        $this->postJson('/api/v1/invoices/'.$invoice->id.'/cancel')->assertConflict();
    }

    public function test_history_pagination_and_date_filters_are_stable_across_multiple_sources(): void
    {
        $actor = $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        for ($i = 0; $i < 26; $i++) {
            $invoice = $this->invoice($student, ['status' => 'paid']);
            InvoicePayment::query()->create(['invoice_id' => $invoice->id, 'student_id' => $student->id, 'amount' => '0.10', 'method' => 'demo-manual', 'paid_at' => '2026-12-12 10:00:00', 'recorded_by' => $actor->id, 'idempotency_key' => (string) Str::uuid()]);
        }
        Wallet::query()->create(['user_id' => $student->id, 'balance' => '1000.00']);
        $plan = MealPlan::query()->create(['id' => 'HISTORY-PAGE', 'name' => 'Weekly', 'price' => '500.25', 'duration_days' => 7, 'meals_included' => 5, 'available' => true]);
        app(MealPlanService::class)->subscribe($student, $plan->id, (string) Str::uuid());
        $first = $this->getJson('/api/v1/payments')->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.total', 27)->json('data');
        $second = $this->getJson('/api/v1/payments?page=2')->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->assertCount(27, array_unique(array_column([...$first, ...$second], 'id')));
        $this->getJson('/api/v1/payments?source=invoice-payment&from=2026-12-12&to=2026-12-12')->assertOk()->assertJsonPath('meta.total', 26);
        $this->getJson('/api/v1/payments?from=2026-12-13&to=2026-12-12')->assertUnprocessable();
        $this->assertDatabaseCount('invoice_payments', 26);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_legacy_wallet_reference_is_read_without_leaking_a_mismatched_wallet_owner(): void
    {
        $student = $this->actor('student');
        $other = User::factory()->create(['role' => 'student']);
        $wallet = Wallet::query()->create(['user_id' => $student->id, 'balance' => '997.75']);
        $otherWallet = Wallet::query()->create(['user_id' => $other->id, 'balance' => '0.00']);
        $plan = MealPlan::query()->create(['id' => 'LEGACY-RECEIPT', 'name' => 'Old plan', 'price' => '2.25', 'duration_days' => 7, 'meals_included' => 5, 'available' => false]);
        $subscription = MealSubscription::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'meal_plan_id' => $plan->id, 'status' => 'expired', 'start_date' => '2020-01-01', 'end_date' => '2020-01-07']);
        $wallet->transactions()->create(['type' => 'purchase', 'amount' => '2.25', 'description' => 'Legacy plan', 'reference_type' => 'meal_plan_subscription', 'reference_id' => $subscription->id]);
        $otherWallet->transactions()->create(['type' => 'purchase', 'amount' => '99.00', 'description' => 'Mismatched reference', 'reference_type' => 'meal_subscription', 'reference_id' => $subscription->id]);
        $this->getJson('/api/v1/payments')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.amount', 2.25);
        $this->actingAs($other)->getJson('/api/v1/payments')->assertOk()->assertJsonPath('data', []);
        $this->assertSame('997.75', $wallet->fresh()->balance);
    }

    public function test_cancellation_has_actor_and_timestamp_and_cannot_change_financial_identity(): void
    {
        $actor = $this->actor();
        $student = User::factory()->create(['role' => 'student']);
        $invoice = $this->invoice($student);
        $this->patchJson('/api/v1/invoices/'.$invoice->id, ['studentId' => $actor->id, 'status' => 'paid'])->assertUnprocessable();
        $this->postJson('/api/v1/invoices/'.$invoice->id.'/cancel')->assertOk();
        $this->assertSame($actor->id, $invoice->fresh()->cancelled_by);
        $this->assertNotNull($invoice->fresh()->cancelled_at);
        $this->assertSame($student->id, $invoice->fresh()->student_id);
    }

    #[DataProvider('restrictedRoles')]
    public function test_finance_endpoints_restrict_guests_and_cafeteria_staff(?string $role): void
    {
        if ($role) {
            $this->actor($role);
        }
        foreach (['invoices', 'invoices/summary', 'payments', 'students'] as $route) {
            $this->getJson('/api/v1/'.$route)->assertStatus($role ? 403 : 401);
        }
    }
}
