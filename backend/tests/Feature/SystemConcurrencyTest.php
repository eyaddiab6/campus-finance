<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\FoodItem;
use App\Models\Invoice;
use App\Models\MealPlan;
use App\Models\User;
use App\Models\Wallet;
use App\Services\DepartmentFinanceService;
use App\Services\PayrollService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Opt-in only: never connects to an application's configured database. */
class SystemConcurrencyTest extends TestCase
{
    private ?PDO $server = null;

    private ?string $ownedDatabase = null;

    private array $connection = [];

    private array $guard = [];

    protected function setUp(): void
    {
        parent::setUp();
        $path = getenv('PHASE5_MYSQL_TEST_CONFIG');
        if (! $path) {
            $this->markTestSkipped('Requires an explicitly owned isolated MySQL 8 Phase 5 server.');
        }
        $settings = json_decode(ltrim(file_get_contents($path), "\xEF\xBB\xBF"), true, flags: JSON_THROW_ON_ERROR);
        $expected = str_replace('\\', '/', realpath($settings['dataDirectory']));
        $this->assertStringStartsWith(strtolower(str_replace('\\', '/', realpath(base_path('../tmp')))).'/phase5-', strtolower($expected));
        $this->assertSame('127.0.0.1', $settings['host']);
        $this->assertNotSame(3306, (int) $settings['port']);
        $this->assertMatchesRegularExpression('/\Acampus_finance_phase5_guard_[a-f0-9]{32}\z/', $settings['guardDatabase']);
        $this->server = new PDO('mysql:host=127.0.0.1;port='.(int) $settings['port'], $settings['username'], $settings['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->assertStringStartsWith('8.', $this->server->query('SELECT VERSION()')->fetchColumn());
        $this->assertSame($settings['serverUuid'], $this->server->query('SELECT @@server_uuid')->fetchColumn());
        $this->assertSame(hash('sha256', $settings['ownerToken']), $this->server->query('SELECT token_hash FROM `'.$settings['guardDatabase'].'`.ownership')->fetchColumn());
        $database = 'campus_finance_phase5_test_'.bin2hex(random_bytes(8));
        $this->server->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->ownedDatabase = $database;
        $this->connection = ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => (int) $settings['port'], 'database' => $database, 'username' => $settings['username'], 'password' => $settings['password'], 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true, 'engine' => 'InnoDB'];
        $this->guard = ['uuid' => $settings['serverUuid'], 'database' => $settings['guardDatabase'], 'hash' => hash('sha256', $settings['ownerToken'])];
        config(['database.default' => 'mysql', 'database.connections.mysql' => $this->connection]);
        DB::purge('mysql');
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->ownedDatabase !== null) {
                DB::disconnect('mysql');
                $this->server?->exec('DROP DATABASE `'.$this->ownedDatabase.'`');
            }
        } finally {
            $this->server = null;
            parent::tearDown();
        }
    }

    private function together(string $table, string $id, array $jobs): array
    {
        $directory = base_path('../tmp/phase5-workers/'.$this->ownedDatabase);
        mkdir($directory, recursive: true);
        $workers = [];
        DB::beginTransaction();
        DB::table($table)->where('id', $id)->lockForUpdate()->first();
        try {
            foreach ($jobs as $index => $job) {
                $path = $directory.'/'.$index.'.json';
                file_put_contents($path, json_encode(['connection' => $this->connection, 'guard' => $this->guard, ...$job], JSON_THROW_ON_ERROR));
                $worker = new Process([PHP_BINARY, base_path('tests/Support/system-worker.php'), $path], base_path());
                $worker->setTimeout(45);
                $worker->start();
                $workers[] = $worker;
            }
            foreach ($workers as $worker) {
                $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY:')), $worker->getErrorOutput());
            }
            usleep(200000);
            foreach ($workers as $worker) {
                $this->assertTrue($worker->isRunning());
                $this->assertStringNotContainsString('RESULT:', $worker->getOutput());
            }
            DB::rollBack();
            $results = [];
            foreach ($workers as $worker) {
                $worker->wait();
                $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput().$worker->getOutput());
                $this->assertSame(1, preg_match('/RESULT:(\{[^\r\n]+\})/', $worker->getOutput(), $matches));
                $results[] = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
        }
    }

    public function test_meal_and_checkout_cannot_spend_the_same_wallet_funds(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $wallet = Wallet::query()->create(['user_id' => $student->id, 'balance' => '10.00']);
        $plan = MealPlan::query()->create(['id' => 'RACE', 'name' => 'Race plan', 'price' => '7.00', 'duration_days' => 7, 'meals_included' => 5, 'available' => true]);
        $food = FoodItem::query()->create(['name' => 'Race meal', 'category' => 'Meals', 'price' => '7.00', 'available' => true]);
        $base = ['studentId' => $student->id, 'key' => (string) Str::uuid()];
        $results = $this->together('users', (string) $student->id, [[...$base, 'operation' => 'meal', 'planId' => $plan->id], [...$base, 'operation' => 'checkout', 'foodId' => $food->id]]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['insufficient', 'ok'], $statuses);
        $this->assertSame('3.00', $wallet->fresh()->balance);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_same_meal_request_replays_once_under_real_contention(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $wallet = Wallet::query()->create(['user_id' => $student->id, 'balance' => '10.00']);
        MealPlan::query()->create(['id' => 'RACE', 'name' => 'Race plan', 'price' => '7.00', 'duration_days' => 7, 'meals_included' => 5, 'available' => true]);
        $job = ['operation' => 'meal', 'studentId' => $student->id, 'planId' => 'RACE', 'key' => (string) Str::uuid()];
        $results = $this->together('users', (string) $student->id, [$job, $job]);
        $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
        $this->assertSame($results[0]['id'], $results[1]['id']);
        $this->assertSame('3.00', $wallet->fresh()->balance);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertDatabaseCount('meal_subscriptions', 1);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_two_staff_cannot_confirm_the_same_invoice_twice_or_post_other_money(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $one = User::factory()->create(['role' => 'accounting']);
        $two = User::factory()->create(['role' => 'admin']);
        $invoice = Invoice::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'type' => 'tuition', 'description' => 'Race tuition', 'amount' => '1.25', 'due_date' => today()->toDateString(), 'status' => 'unpaid']);
        $base = ['operation' => 'invoice', 'invoiceId' => $invoice->id, 'key' => (string) Str::uuid()];
        $results = $this->together('invoices', $invoice->id, [[...$base, 'actorId' => $one->id], [...$base, 'actorId' => $two->id]]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['conflict', 'ok'], $statuses);
        $this->assertDatabaseCount('invoice_payments', 1);
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertDatabaseCount('wallet_transactions', 0);
        $this->assertDatabaseCount('financial_records', 0);
    }

    public function test_salary_and_manual_expense_cannot_overdraw_shared_department_funds(): void
    {
        $one = User::factory()->create(['role' => 'accounting']);
        $two = User::factory()->create(['role' => 'admin']);
        $department = Department::query()->create(['code' => 'RACE', 'name' => 'Race department', 'active' => true]);
        $employee = Employee::query()->create(['code' => 'RACE', 'full_name' => 'Race employee', 'department_id' => $department->id, 'base_salary' => '7.00', 'active' => true]);
        app(DepartmentFinanceService::class)->record($one, $department, ['kind' => 'allocation', 'category' => 'Allocation', 'amount' => '10.00', 'date' => today()->toDateString(), 'description' => 'Race funding'], (string) Str::uuid());
        $salary = app(PayrollService::class)->generate($one, ['employeeId' => $employee->id, 'month' => today()->format('Y-m'), 'shiftAllowance' => '0', 'deductions' => '0'], (string) Str::uuid())['record'];
        $results = $this->together('departments', $department->id, [['operation' => 'salary', 'actorId' => $one->id, 'salaryId' => $salary->id], ['operation' => 'expense', 'actorId' => $two->id, 'departmentId' => $department->id, 'key' => (string) Str::uuid()]]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['conflict', 'ok'],$statuses);
        $summary = app(DepartmentFinanceService::class)->summary($department);
        $this->assertEquals(3,$summary['remainingBalance']);
        $this->assertEquals(7,$summary['totalExpenses']);
        $this->assertSame(1,$summary['expenseCount']);
    }
}
