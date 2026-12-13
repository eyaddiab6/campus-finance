<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\FinancialRecord;
use App\Models\PayrollRecord;
use App\Models\User;
use App\Services\DepartmentFinanceService;
use App\Services\PayrollService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Opt-in integration tests; never use the application's configured database. */
class FinanceConcurrencyTest extends TestCase
{
    private ?PDO $server = null;

    private ?string $ownedDatabase = null;

    private array $connection = [];

    protected function setUp(): void
    {
        parent::setUp();
        $path = getenv('PHASE3_MYSQL_TEST_CONFIG');
        if (! $path) {
            $this->markTestSkipped('Set PHASE3_MYSQL_TEST_CONFIG to an explicitly isolated MySQL/InnoDB instance configuration.');
        }
        $settings = json_decode(ltrim(file_get_contents($path), "\xEF\xBB\xBF"), true, flags: JSON_THROW_ON_ERROR);
        $tmp = str_replace('\\', '/', realpath(base_path('../tmp'))).'/phase3-';
        $expected = str_replace('\\', '/', realpath($settings['dataDirectory']));
        $this->assertStringStartsWith(strtolower($tmp), strtolower($expected), 'Only a workspace-local Phase 3 test instance is allowed.');
        $this->assertSame('127.0.0.1', $settings['host']);
        $this->assertNotSame(3306, (int) $settings['port'], 'Do not connect to the normal application database port.');
        $this->server = new PDO('mysql:host=127.0.0.1;port='.(int) $settings['port'], $settings['username'], $settings['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $actual = rtrim(str_replace('\\', '/', $this->server->query('SELECT @@datadir')->fetchColumn()), '/');
        $this->assertSame(strtolower($expected), strtolower($actual), 'The connected server must own the exact isolated data directory.');

        $database = 'campus_finance_phase3_test_'.strtolower(Str::random(12));
        $this->server->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $this->ownedDatabase = $database;
        $this->connection = [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => (int) $settings['port'],
            'database' => $this->ownedDatabase, 'username' => $settings['username'], 'password' => $settings['password'],
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true, 'engine' => 'InnoDB',
        ];
        config(['database.default' => 'mysql', 'database.connections.mysql' => $this->connection]);
        DB::purge('mysql');
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->ownedDatabase !== null) {
                DB::disconnect('mysql');
                // This name was generated and created exclusively by this test.
                if (preg_match('/\Acampus_finance_phase3_test_[a-z0-9]+\z/', $this->ownedDatabase)) {
                    $this->server?->exec('DROP DATABASE `'.$this->ownedDatabase.'`');
                }
            }
        } finally {
            $this->server = null;
            parent::tearDown();
        }
    }

    private function runTogether(Department $department, array $jobs): array
    {
        $directory = base_path('../tmp/phase3-workers/'.$this->ownedDatabase);
        mkdir($directory, recursive: true);
        $processes = [];
        DB::beginTransaction();
        Department::query()->whereKey($department->id)->lockForUpdate()->firstOrFail();
        try {
            foreach ($jobs as $index => $job) {
                $path = $directory.'/'.$index.'.json';
                file_put_contents($path, json_encode(['connection' => $this->connection, ...$job], JSON_THROW_ON_ERROR));
                $process = new Process([PHP_BINARY, base_path('tests/Support/finance-worker.php'), $path], base_path());
                $process->setTimeout(30);
                $process->start();
                $processes[] = $process;
            }
            foreach ($processes as $process) {
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'READY:')), $process->getErrorOutput());
            }
            // Both independent connections are started while the same department row is held.
            usleep(200000);
            foreach ($processes as $process) {
                $this->assertTrue($process->isRunning());
                $this->assertStringNotContainsString('RESULT:', $process->getOutput(), 'A payment must wait for the department row lock.');
            }
            DB::rollBack();
            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
                $this->assertSame(1, preg_match('/RESULT:(\{[^\r\n]+\})/', $process->getOutput(), $matches));
                $results[] = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
        }
    }

    private function fixture(string $funding = '0.00'): array
    {
        $department = Department::query()->create(['code' => 'SCIENCE', 'name' => 'Science', 'active' => true]);
        $first = User::factory()->create(['role' => 'accounting']);
        $second = User::factory()->create(['role' => 'admin']);
        $employee = Employee::query()->create(['code' => 'EMP01', 'full_name' => 'Staff', 'department_id' => $department->id, 'base_salary' => '1000.10']);
        if ($funding !== '0.00') {
            app(DepartmentFinanceService::class)->record($first, $department, $this->recordData('allocation', $funding), (string) Str::uuid());
        }

        return [$department, $first, $second, $employee];
    }

    private function recordData(string $kind, string $amount): array
    {
        return ['kind' => $kind, 'amount' => $amount, 'category' => $kind === 'allocation' ? 'Allocation' : 'Supplies', 'date' => now()->toDateString(), 'description' => 'Authorized funding or expense'];
    }

    private function salaryData(Employee $employee): array
    {
        return ['employeeId' => $employee->id, 'month' => '2026-12', 'shiftAllowance' => '0.20', 'deductions' => '0.10'];
    }

    public function test_duplicate_payroll_requests_create_one_salary_snapshot(): void
    {
        [$department, $actor, , $employee] = $this->fixture();
        $job = ['operation' => 'generate', 'actorId' => $actor->id, 'key' => (string) Str::uuid(), 'data' => $this->salaryData($employee)];
        $results = $this->runTogether($department, [$job, $job]);
        $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
        $this->assertSame($results[0]['id'], $results[1]['id']);
        $this->assertDatabaseCount('payroll_records', 1);
        $this->assertSame(1000.2, (float) PayrollRecord::query()->sole()->net_salary);
    }

    public function test_duplicate_allocations_do_not_credit_department_twice(): void
    {
        [$department, $actor] = $this->fixture();
        $job = ['operation' => 'record', 'actorId' => $actor->id, 'departmentId' => $department->id, 'key' => (string) Str::uuid(), 'data' => $this->recordData('allocation', '0.30')];
        $results = $this->runTogether($department, [$job, $job]);
        $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
        $this->assertSame($results[0]['id'], $results[1]['id']);
        $this->assertDatabaseCount('financial_records', 1);
        $this->assertSame(30, app(DepartmentFinanceService::class)->balanceCents($department));
    }

    public function test_different_accountants_cannot_concurrently_overdraw_a_budget(): void
    {
        [$department, $first, $second] = $this->fixture('0.30');
        $job = ['operation' => 'record', 'departmentId' => $department->id, 'data' => $this->recordData('expense', '0.20')];
        $results = $this->runTogether($department, [[...$job, 'actorId' => $first->id, 'key' => (string) Str::uuid()], [...$job, 'actorId' => $second->id, 'key' => (string) Str::uuid()]]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['conflict', 'ok'], $statuses);
        $this->assertSame(10, app(DepartmentFinanceService::class)->balanceCents($department));
        $this->assertDatabaseCount('financial_records', 2);
    }

    public function test_parallel_payment_confirmation_counts_the_salary_once(): void
    {
        [$department, $first, $second, $employee] = $this->fixture('2000.00');
        $record = app(PayrollService::class)->generate($first, $this->salaryData($employee), (string) Str::uuid())['record'];
        $job = ['operation' => 'pay', 'recordId' => $record->id];
        $results = $this->runTogether($department, [[...$job, 'actorId' => $first->id], [...$job, 'actorId' => $second->id]]);
        $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
        $this->assertSame(99980, app(DepartmentFinanceService::class)->balanceCents($department));
        $this->assertDatabaseCount('financial_records', 1);
    }

    public function test_salary_and_manual_expense_share_the_same_budget_lock(): void
    {
        [$department, $first, $second, $employee] = $this->fixture('1000.30');
        $record = app(PayrollService::class)->generate($first, $this->salaryData($employee), (string) Str::uuid())['record'];
        $results = $this->runTogether($department, [
            ['operation' => 'pay', 'recordId' => $record->id, 'actorId' => $first->id],
            ['operation' => 'record', 'actorId' => $second->id, 'departmentId' => $department->id, 'key' => (string) Str::uuid(), 'data' => $this->recordData('expense', '0.20')],
        ]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['conflict', 'ok'], $statuses);
        $this->assertContains(app(DepartmentFinanceService::class)->balanceCents($department), [10, 100010]);
    }

    public function test_voiding_income_and_recording_an_expense_cannot_both_overdraw_funds(): void
    {
        [$department, $first, $second] = $this->fixture('0.30');
        $record = FinancialRecord::query()->sole();
        $results = $this->runTogether($department, [
            ['operation' => 'void', 'recordId' => $record->id, 'actorId' => $first->id, 'departmentId' => $department->id],
            ['operation' => 'record', 'actorId' => $second->id, 'departmentId' => $department->id, 'key' => (string) Str::uuid(), 'data' => $this->recordData('expense', '0.20')],
        ]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['conflict', 'ok'], $statuses);
        $this->assertContains(app(DepartmentFinanceService::class)->balanceCents($department), [0, 10]);
    }
}
