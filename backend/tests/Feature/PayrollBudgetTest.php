<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\FoodItem;
use App\Models\FoodOrder;
use App\Models\PayrollRecord;
use App\Models\User;
use App\Models\Wallet;
use App\Services\OrderService;
use Database\Seeders\DepartmentFinanceSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PayrollBudgetTest extends TestCase
{
    use RefreshDatabase;

    private function financeUser(string $role = 'accounting'): User
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    private function department(string $code = 'SCIENCE'): string
    {
        return $this->postJson('/api/v1/departments', ['code' => $code, 'name' => $code.' Department'])
            ->assertCreated()->json('data.id');
    }

    private function employee(string $department, string $code = 'EMP01', string $salary = '1000.10'): string
    {
        return $this->postJson('/api/v1/employees', [
            'code' => $code, 'fullName' => 'Ali Employee', 'departmentId' => $department, 'baseSalary' => $salary,
        ])->assertCreated()->json('data.id');
    }

    private function entry(string $department, string $kind = 'allocation', string $amount = '2000.00', ?string $key = null)
    {
        return $this->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())->postJson('/api/v1/departments/'.$department.'/records', [
            'kind' => $kind, 'category' => $kind === 'allocation' ? 'Allocation' : 'Supplies',
            'amount' => $amount, 'date' => now()->toDateString(), 'description' => 'Approved department funding',
        ]);
    }

    private function payroll(string $employee, ?string $key = null, array $extra = [])
    {
        return $this->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())->postJson('/api/v1/payroll-records', [
            'employeeId' => $employee, 'month' => now()->format('Y-m'),
            'shiftAllowance' => '0.20', 'deductions' => '0.10', ...$extra,
        ]);
    }

    public function test_accounting_can_manage_employees_and_history_survives_archiving(): void
    {
        $this->financeUser();
        $department = $this->department();
        $employee = $this->employee($department);
        $this->getJson('/api/v1/employees?search=Ali')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/employees/'.$employee)->assertOk()->assertJsonPath('data.departmentId', $department);
        $record = $this->payroll($employee)->assertCreated()->json('data.id');
        $this->putJson('/api/v1/employees/'.$employee, ['fullName' => 'Renamed', 'baseSalary' => '9000.00'])
            ->assertOk()->assertJsonPath('data.baseSalary', 9000);
        $this->getJson('/api/v1/payroll-records?employeeId='.$employee)->assertOk()
            ->assertJsonPath('data.0.employeeName', 'Ali Employee')->assertJsonPath('data.0.baseSalary', 1000.1);
        $this->deleteJson('/api/v1/employees/'.$employee)->assertNoContent();
        $this->getJson('/api/v1/employees')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/employees?includeArchived=1')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/payroll-records/'.$record)->assertOk();
        $this->payroll($employee, extra: ['month' => '2026-10'])->assertUnprocessable();
    }

    public function test_salary_uses_exact_authoritative_snapshot_and_idempotency(): void
    {
        $this->financeUser();
        $department = $this->department();
        $employee = $this->employee($department);
        $key = (string) Str::uuid();
        $record = $this->payroll($employee, $key, ['baseSalary' => '0.01', 'netSalary' => '999999.00'])->assertCreated()
            ->assertJsonPath('data.baseSalary', 1000.1)->assertJsonPath('data.shiftAllowance', 0.2)
            ->assertJsonPath('data.netSalary', 1000.2)->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->payroll($employee, strtoupper($key))->assertOk()->assertJsonPath('data.id', $record);
        $this->payroll($employee, $key, ['deductions' => '0.20'])->assertConflict();
        $this->payroll($employee)->assertConflict();
        $this->assertDatabaseCount('payroll_records', 1);
    }

    public function test_salary_payment_is_once_only_and_is_a_department_expense(): void
    {
        $this->financeUser('admin');
        $department = $this->department();
        $employee = $this->employee($department);
        $this->entry($department)->assertCreated();
        $record = $this->payroll($employee)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/payroll-records/'.$record.'/pay')->assertOk()->assertJsonPath('data.status', 'paid');
        $this->postJson('/api/v1/payroll-records/'.$record.'/pay')->assertOk();
        $this->getJson('/api/v1/departments/'.$department.'/summary')->assertOk()
            ->assertJsonPath('data.totalIncome', 2000)->assertJsonPath('data.totalExpenses', 1000.2)
            ->assertJsonPath('data.remainingBalance', 999.8)->assertJsonPath('data.expenseCount', 1);
        $this->getJson('/api/v1/departments/'.$department.'/records')->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertDatabaseCount('financial_records', 1); // Payroll is read from its source, not copied.
    }

    public function test_salary_payment_cannot_overdraw_department_and_failure_keeps_it_pending(): void
    {
        $this->financeUser();
        $department = $this->department();
        $employee = $this->employee($department);
        $record = $this->payroll($employee)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/payroll-records/'.$record.'/pay')->assertConflict();
        $this->getJson('/api/v1/payroll-records/'.$record)->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.paidAt', null);
    }

    public function test_budget_allocation_expenses_voiding_and_key_conflicts(): void
    {
        $actor = $this->financeUser();
        $department = $this->department();
        $key = (string) Str::uuid();
        $allocation = $this->entry($department, amount: '0.30', key: $key)->assertCreated()->json('data.id');
        $this->entry($department, amount: '0.30', key: strtoupper($key))->assertOk()->assertJsonPath('data.id', $allocation);
        $this->entry($department, amount: '0.31', key: $key)->assertConflict();
        $expense = $this->entry($department, 'expense', '0.20')->assertCreated()->json('data.id');
        $this->getJson('/api/v1/departments/'.$department.'/summary')->assertOk()->assertJsonPath('data.remainingBalance', 0.1);
        $this->entry($department, 'expense', '0.11')->assertConflict();
        $this->deleteJson('/api/v1/departments/'.$department.'/records/'.$allocation)->assertConflict();
        $this->deleteJson('/api/v1/departments/'.$department.'/records/'.$expense)->assertNoContent();
        $this->deleteJson('/api/v1/departments/'.$department.'/records/'.$expense)->assertNoContent();
        $this->getJson('/api/v1/departments/'.$department.'/records?includeVoided=1')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/departments/'.$department.'/summary')->assertOk()->assertJsonPath('data.remainingBalance', 0.3);
        $this->assertDatabaseHas('financial_records', ['id' => $expense, 'voided_by' => $actor->id]);
        $other = $this->department('OTHER');
        $this->entry($other, key: $key)->assertConflict();
        $this->deleteJson('/api/v1/departments/'.$other.'/records/'.$allocation)->assertNotFound();
    }

    public function test_completed_cafeteria_sales_are_derived_once_and_cancelled_orders_are_excluded(): void
    {
        $this->financeUser();
        $cafeteria = $this->department('CAFETERIA');
        $other = $this->department();
        $student = User::factory()->create(['role' => 'student']);
        foreach (['completed', 'cancelled', 'ready', 'pending'] as $status) {
            FoodOrder::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id,
                'idempotency_key' => (string) Str::uuid(), 'status' => $status, 'total_amount' => '12.35']);
        }
        for ($i = 0; $i < 2; $i++) {
            $this->getJson('/api/v1/departments/'.$cafeteria.'/summary')->assertOk()
                ->assertJsonPath('data.totalIncome', 12.35)->assertJsonPath('data.incomeCount', 1);
        }
        $this->getJson('/api/v1/cafeteria/sales')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.totalAmount', 12.35);
        $this->getJson('/api/v1/departments/'.$cafeteria.'/records')->assertOk()
            ->assertJsonPath('data.0.source', 'cafeteria-sale')->assertJsonPath('data.0.readOnly', true);
        $this->getJson('/api/v1/departments/'.$other.'/summary')->assertOk()->assertJsonPath('data.totalIncome', 0);
        $this->assertDatabaseCount('financial_records', 0);
    }

    public function test_reports_and_pagination_use_all_filtered_rows_not_just_one_page(): void
    {
        $this->financeUser();
        $department = $this->department();
        for ($i = 0; $i < 26; $i++) {
            $employee = $this->employee($department, 'EMP'.$i, '0.10');
            $this->payroll($employee, extra: ['shiftAllowance' => '0.20', 'deductions' => '0.10'])->assertCreated();
        }
        $query = '?month='.now()->format('Y-m').'&departmentId='.$department;
        $this->getJson('/api/v1/payroll-records'.$query)->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.total', 26);
        $this->getJson('/api/v1/payroll-records'.$query.'&page=2')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/payroll/summary'.$query)->assertOk()->assertJsonPath('data.totalPayroll', 5.2)->assertJsonPath('data.pendingPayroll', 5.2);
        $this->getJson('/api/v1/payroll/report'.$query)->assertOk()->assertJsonCount(26, 'data.records');
        $this->entry($department)->assertCreated();
        for ($i = 0; $i < 26; $i++) {
            $this->entry($department, 'expense', '0.10')->assertCreated();
        }
        $this->getJson('/api/v1/departments/'.$department.'/records?page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 27);
        $this->getJson('/api/v1/departments/'.$department.'/report')->assertOk()->assertJsonCount(27, 'data.records')
            ->assertJsonPath('data.summary.totalExpenses', 2.6)->assertJsonPath('data.summary.expensesByCategory.Supplies', 2.6);
    }

    public static function invalidPayroll(): array
    {
        return [['shiftAllowance', '-1.00'], ['deductions', '0.001'], ['month', '2026-13'], ['shiftAllowance', '1e2'], ['deductions', '99999999.99']];
    }

    #[DataProvider('invalidPayroll')]
    public function test_invalid_payroll_does_not_create_records(string $field, string $value): void
    {
        $this->financeUser();
        $employee = $this->employee($this->department());
        $this->payroll($employee, extra: [$field => $value])->assertUnprocessable();
        $this->assertDatabaseCount('payroll_records', 0);
    }

    public function test_invalid_inputs_inactive_departments_and_missing_keys_are_rejected(): void
    {
        $this->financeUser();
        $department = $this->department();
        $employee = $this->employee($department);
        $this->postJson('/api/v1/payroll-records', ['employeeId' => $employee])->assertUnprocessable();
        $this->postJson('/api/v1/employees', ['code' => 'EMP01', 'fullName' => 'Duplicate', 'departmentId' => $department, 'baseSalary' => '1.00'])->assertUnprocessable();
        $this->entry($department, amount: '0.001')->assertUnprocessable();
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/departments/'.$department.'/records', [
            'kind' => 'income', 'category' => 'Cafeteria sales', 'amount' => '1.00', 'date' => now()->addDay()->toDateString(), 'description' => 'Invalid',
        ])->assertUnprocessable();
        $this->putJson('/api/v1/departments/'.$department, ['active' => false])->assertOk();
        $this->entry($department)->assertConflict();
        $this->payroll($employee)->assertConflict();
        $this->getJson('/api/v1/payroll-records?month=bad')->assertUnprocessable();
        $this->getJson('/api/v1/employees?page=0')->assertUnprocessable();
    }

    public function test_request_keys_are_scoped_to_the_actor_and_voided_replays_stay_voided(): void
    {
        $this->financeUser();
        $department = $this->department();
        $key = (string) Str::uuid();
        $id = $this->entry($department, key: $key)->assertCreated()->json('data.id');
        $this->deleteJson('/api/v1/departments/'.$department.'/records/'.$id)->assertNoContent();
        $this->entry($department, key: $key)->assertOk()->assertJsonPath('data.status', 'voided');
        $this->financeUser('admin');
        $this->entry($department, key: $key)->assertCreated();
        $this->assertDatabaseCount('financial_records', 2);
    }

    public function test_database_unique_constraints_back_up_financial_duplicate_checks(): void
    {
        $actor = $this->financeUser();
        $department = $this->department();
        $employee = $this->employee($department);
        $this->payroll($employee)->assertCreated();
        $this->expectException(QueryException::class);
        $record = DB::table('payroll_records')->first();
        DB::table('payroll_records')->insert([...get_object_vars($record), 'id' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid()]);
    }

    public static function restrictedRoles(): array
    {
        return [['student'], ['cafeteria-staff'], [null]];
    }

    public function test_malformed_fields_return_validation_errors_and_do_not_create_data(): void
    {
        $this->financeUser();
        $this->postJson('/api/v1/departments', ['code' => ['bad'], 'name' => 'Invalid'])->assertUnprocessable();
        $department = $this->department();
        $this->postJson('/api/v1/employees', ['code' => ['bad'], 'fullName' => 'Invalid', 'departmentId' => $department, 'baseSalary' => '1.00'])->assertUnprocessable();
        $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/departments/'.$department.'/records', [
            'kind' => 'income', 'category' => ['bad'], 'amount' => '1.00', 'date' => now()->toDateString(), 'description' => 'Invalid',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('financial_records', 0);
    }

    public function test_successful_payroll_replay_survives_employee_archiving_and_salary_changes(): void
    {
        $this->financeUser();
        $department = $this->department();
        $employee = $this->employee($department);
        $key = (string) Str::uuid();
        $record = $this->payroll($employee, $key)->assertCreated()->json('data.id');
        $this->deleteJson('/api/v1/employees/'.$employee)->assertNoContent();
        $this->payroll($employee, $key)->assertOk()->assertJsonPath('data.id', $record)->assertJsonPath('data.baseSalary', 1000.1);
    }

    public function test_patch_updates_are_validated_as_updates_and_cafeteria_identity_is_immutable(): void
    {
        $this->financeUser('admin');
        $department = $this->department('CAFETERIA');
        $employee = $this->employee($department);
        $this->patchJson('/api/v1/employees/'.$employee, ['baseSalary' => '3000.25'])->assertOk()->assertJsonPath('data.baseSalary', 3000.25);
        $this->patchJson('/api/v1/departments/'.$department, ['name' => 'Campus Cafeteria'])->assertOk();
        $this->patchJson('/api/v1/departments/'.$department, ['code' => 'OTHER'])->assertUnprocessable();
    }

    public function test_payroll_payment_rolls_back_if_the_paid_record_cannot_be_saved(): void
    {
        $this->financeUser();
        $department = $this->department();
        $employee = $this->employee($department);
        $this->entry($department)->assertCreated();
        $id = $this->payroll($employee)->assertCreated()->json('data.id');
        PayrollRecord::updating(function ($record): void {
            if ($record->status === 'paid') {
                throw new \RuntimeException('Injected payment persistence failure');
            }
        });
        try {
            $this->postJson('/api/v1/payroll-records/'.$id.'/pay')->assertStatus(500);
            $this->assertDatabaseHas('payroll_records', ['id' => $id, 'status' => 'pending', 'paid_at' => null, 'paid_by' => null]);
            $this->getJson('/api/v1/departments/'.$department.'/summary')->assertOk()->assertJsonPath('data.totalExpenses', 0);
        } finally {
            PayrollRecord::flushEventListeners();
        }
    }

    public function test_other_departments_months_and_reserved_source_categories_are_isolated(): void
    {
        $this->financeUser();
        $department = $this->department();
        $other = $this->department('OTHER');
        $this->entry($department)->assertCreated();
        $this->getJson('/api/v1/departments/'.$other.'/records')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/departments/'.$department.'/summary?month=2020-01')->assertOk()->assertJsonPath('data.totalIncome', 0);
        foreach (['Payroll', 'Cafeteria sales'] as $category) {
            $this->withHeader('Idempotency-Key', (string) Str::uuid())->postJson('/api/v1/departments/'.$department.'/records', [
                'kind' => 'income', 'category' => $category, 'amount' => '1.00', 'date' => now()->toDateString(), 'description' => 'Duplicate source',
            ])->assertUnprocessable();
        }
    }

    public function test_real_order_status_flow_reaches_financial_sales_once_and_cancellation_is_excluded(): void
    {
        $accountant = $this->financeUser();
        $department = $this->department('CAFETERIA');
        $student = User::factory()->create(['role' => 'student']);
        Wallet::query()->create(['user_id' => $student->id, 'balance' => '100.00']);
        $food = FoodItem::query()->create(['name' => 'Meal', 'category' => 'Lunch', 'price' => '12.35', 'available' => true]);
        $first = app(OrderService::class)->checkout($student, [$food->id => 1], (string) Str::uuid())['order'];
        $second = app(OrderService::class)->checkout($student, [$food->id => 1], (string) Str::uuid())['order'];
        $this->financeUser('cafeteria-staff');
        foreach (['preparing', 'ready', 'completed'] as $status) {
            $this->patchJson('/api/v1/orders/'.$first->id.'/status', ['status' => $status])->assertOk();
        }
        $this->patchJson('/api/v1/orders/'.$first->id.'/status', ['status' => 'completed'])->assertConflict();
        $this->patchJson('/api/v1/orders/'.$second->id.'/status', ['status' => 'cancelled'])->assertOk();
        $this->actingAs($accountant)->getJson('/api/v1/departments/'.$department.'/report')->assertOk()
            ->assertJsonCount(1, 'data.records')->assertJsonPath('data.summary.totalIncome', 12.35);
        $this->getJson('/api/v1/cafeteria/sales')->assertOk()->assertJsonPath('meta.total', 1);
        $this->assertDatabaseCount('financial_records', 0);
    }

    public function test_seeded_employee_records_are_not_reset_or_duplicated_on_reseeding(): void
    {
        $this->seed(DepartmentFinanceSeeder::class);
        $employee = Employee::query()->where('code', 'EMP001')->firstOrFail();
        $employee->update(['base_salary' => '7000.25']);
        $this->seed(DepartmentFinanceSeeder::class);
        $this->assertDatabaseCount('employees', 2);
        $this->assertDatabaseCount('departments', 2);
        $this->assertSame('7000.25', $employee->fresh()->base_salary);
        $this->assertDatabaseCount('financial_records', 0);
    }

    public function test_nested_financial_routes_enforce_roles_for_existing_records(): void
    {
        $this->financeUser();
        $department = $this->department();
        $employee = $this->employee($department);
        $record = $this->payroll($employee)->assertCreated()->json('data.id');
        $entry = $this->entry($department)->assertCreated()->json('data.id');
        foreach (['student', 'cafeteria-staff'] as $role) {
            $this->financeUser($role);
            $this->getJson('/api/v1/employees/'.$employee)->assertForbidden();
            $this->putJson('/api/v1/employees/'.$employee, ['baseSalary' => '1.00'])->assertForbidden();
            $this->deleteJson('/api/v1/employees/'.$employee)->assertForbidden();
            $this->postJson('/api/v1/payroll-records/'.$record.'/pay')->assertForbidden();
            $this->getJson('/api/v1/departments/'.$department.'/report')->assertForbidden();
            $this->getJson('/api/v1/departments/'.$department.'/records')->assertForbidden();
            $this->postJson('/api/v1/departments/'.$department.'/records', [])->assertForbidden();
            $this->deleteJson('/api/v1/departments/'.$department.'/records/'.$entry)->assertForbidden();
        }
    }

    #[DataProvider('restrictedRoles')]
    public function test_financial_endpoints_restrict_students_staff_and_guests(?string $role): void
    {
        if ($role) {
            $this->financeUser($role);
        }
        $status = $role ? 403 : 401;
        foreach (['departments', 'employees', 'payroll-records', 'payroll/summary', 'payroll/report'] as $endpoint) {
            $this->getJson('/api/v1/'.$endpoint)->assertStatus($status);
        }
        $this->postJson('/api/v1/employees', [])->assertStatus($status);
        $this->postJson('/api/v1/payroll-records', [])->assertStatus($status);
        $this->postJson('/api/v1/departments', [])->assertStatus($status);
    }
}
