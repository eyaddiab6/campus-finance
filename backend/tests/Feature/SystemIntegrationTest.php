<?php

namespace Tests\Feature;

use App\Models\FoodItem;
use App\Models\MealPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SystemIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_cafeteria_and_accounting_share_original_financial_sources_without_double_posting(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $staff = User::factory()->create(['role' => 'cafeteria-staff']);
        $accounting = User::factory()->create(['role' => 'accounting']);
        $plan = MealPlan::query()->create(['id' => 'SHARED', 'name' => 'Shared plan', 'price' => '100.25', 'duration_days' => 7, 'meals_included' => 5, 'available' => true]);
        $food = FoodItem::query()->create(['name' => 'Shared meal', 'category' => 'Meals', 'price' => '10.10', 'available' => true]);
        $this->withHeaders(['Origin' => 'http://localhost:4200', 'Referer' => 'http://localhost:4200/'])->actingAs($student);
        $this->getJson('/api/v1/wallet')->assertOk()->assertJsonPath('data.balance', 0);
        $topup = ['amount' => '1000.00', 'idempotencyKey' => (string) Str::uuid()];
        $this->postJson('/api/v1/wallet/top-ups', $topup)->assertCreated();
        $this->postJson('/api/v1/wallet/top-ups', $topup)->assertOk();
        $mealKey = ['Idempotency-Key' => (string) Str::uuid()];
        $subscription = $this->postJson('/api/v1/meal-plans/SHARED/subscribe', [], $mealKey)->assertCreated()->assertJsonPath('data.invoiceId', null)->json('data.id');
        $this->postJson('/api/v1/meal-plans/SHARED/subscribe', [], $mealKey)->assertOk()->assertJsonPath('data.id', $subscription);
        $this->assertDatabaseCount('invoices', 0);
        $orders = [];
        foreach ([2, 1] as $quantity) {
            $this->postJson('/api/v1/cart/items/'.$food->id, ['quantity' => $quantity])->assertOk();
            $key = ['Idempotency-Key' => (string) Str::uuid()];
            $order = $this->postJson('/api/v1/orders/checkout', [], $key)->assertCreated()->json('data');
            $this->postJson('/api/v1/orders/checkout', [], $key)->assertOk()->assertJsonPath('data.id', $order['id']);
            $orders[] = $order['id'];
        }
        $this->actingAs($staff);
        foreach (['preparing', 'ready', 'completed'] as $status) {
            $this->patchJson('/api/v1/orders/'.$orders[0].'/status', ['status' => $status])->assertOk();
        }
        $this->patchJson('/api/v1/orders/'.$orders[0].'/status', ['status' => 'completed'])->assertConflict();
        $this->patchJson('/api/v1/orders/'.$orders[0].'/status', ['status' => 'cancelled'])->assertConflict();
        $this->patchJson('/api/v1/orders/'.$orders[1].'/status', ['status' => 'cancelled'])->assertOk();
        $this->patchJson('/api/v1/orders/'.$orders[1].'/status', ['status' => 'cancelled'])->assertConflict();
        $this->actingAs($accounting);
        $department = $this->postJson('/api/v1/departments', ['code' => 'CAFETERIA', 'name' => 'Campus Cafeteria'])->assertCreated()->json('data.id');
        $base = '/api/v1/departments/'.$department;
        $this->getJson('/api/v1/cafeteria/sales')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $orders[0]);
        $this->getJson($base.'/summary')->assertOk()->assertJsonPath('data.totalIncome', 20.2);
        $tuition = $this->postJson('/api/v1/invoices', ['studentId' => (string) $student->id, 'type' => 'tuition', 'description' => 'Shared tuition', 'amount' => '500.25', 'dueDate' => today()->toDateString()], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $payKey = ['Idempotency-Key' => (string) Str::uuid()];
        $receipt = $this->postJson('/api/v1/invoices/'.$tuition.'/payments', ['method' => 'cash', 'amount' => '0.01'], $payKey)->assertCreated()->assertJsonPath('data.amount', 500.25)->json('data.id');
        $this->postJson('/api/v1/invoices/'.$tuition.'/payments', ['method' => 'cash'], $payKey)->assertOk()->assertJsonPath('data.id', $receipt);
        $this->getJson($base.'/summary')->assertOk()->assertJsonPath('data.totalIncome', 20.2);
        $allocation = ['kind' => 'allocation', 'category' => 'Allocation', 'amount' => '200.00', 'date' => today()->toDateString(), 'description' => 'Shared funding'];
        $allocationKey = ['Idempotency-Key' => (string) Str::uuid()];
        $this->postJson($base.'/records', $allocation, $allocationKey)->assertCreated();
        $this->postJson($base.'/records', $allocation, $allocationKey)->assertOk();
        $employee = $this->postJson('/api/v1/employees', ['code' => 'EMP-SHARED', 'fullName' => 'Shared employee', 'departmentId' => $department, 'baseSalary' => '100.10'])->assertCreated()->json('data.id');
        $salary = $this->postJson('/api/v1/payroll-records', ['employeeId' => $employee, 'month' => now()->format('Y-m'), 'shiftAllowance' => '0.20', 'deductions' => '0.10'], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->assertJsonPath('data.netSalary', 100.2)->json('data.id');
        $this->postJson('/api/v1/payroll-records/'.$salary.'/pay')->assertOk();
        $this->postJson('/api/v1/payroll-records/'.$salary.'/pay')->assertOk();
        $this->getJson($base.'/summary')->assertOk()->assertJsonPath('data.totalIncome', 220.2)->assertJsonPath('data.totalExpenses', 100.2)->assertJsonPath('data.remainingBalance', 120);
        $this->getJson($base.'/records')->assertOk()->assertJsonPath('meta.total', 3);
        $this->assertDatabaseCount('financial_records', 1);
        $this->assertDatabaseCount('invoice_payments', 1);
        $this->assertDatabaseCount('payroll_records', 1);
        $this->actingAs($student);
        $this->getJson('/api/v1/wallet')->assertOk()->assertJsonPath('data.balance', 879.55)->assertJsonPath('data.spent', 120.45);
        $this->getJson('/api/v1/wallet/transactions')->assertOk()->assertJsonPath('meta.total', 5);
        $this->getJson('/api/v1/payments')->assertOk()->assertJsonPath('meta.total', 2);
        $this->deleteJson('/api/v1/meal-subscriptions/'.$subscription)->assertOk();
        $this->getJson('/api/v1/payments')->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertDatabaseCount('wallet_transactions', 5);
        $other = User::factory()->create(['role' => 'student']);
        $this->actingAs($other)->getJson('/api/v1/payments')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/invoices/'.$tuition)->assertForbidden();
    }

    #[DataProvider('roles')]
    public function test_all_modules_obey_the_same_shared_role_matrix(?string $role): void
    {
        if ($role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
        }
        foreach ([
            'profile' => ['student', 'accounting', 'admin', 'cafeteria-staff'],
            'wallet' => ['student'], 'meal-plans' => ['student'], 'cart' => ['student'],
            'orders' => ['student', 'cafeteria-staff', 'admin'], 'orders/summary' => ['student', 'cafeteria-staff', 'admin'],
            'invoices' => ['student', 'accounting', 'admin'], 'payments' => ['student', 'accounting', 'admin'],
            'employees' => ['accounting', 'admin'], 'departments' => ['accounting', 'admin'],
            'payroll-records' => ['accounting', 'admin'], 'cafeteria/sales' => ['accounting', 'admin'],
        ] as $path => $allowed) {
            $this->withHeaders(['Origin' => 'http://localhost:4200', 'Referer' => 'http://localhost:4200/'])->getJson('/api/v1/'.$path)->assertStatus($role === null ? 401 : (in_array($role, $allowed, true) ? 200 : 403));
        }
    }

    public static function roles(): array
    {
        return [['student'], ['accounting'], ['admin'], ['cafeteria-staff'], [null]];
    }
}
