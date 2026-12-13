<?php

namespace Tests\Feature;

use App\Models\FoodItem;
use App\Models\MealPlan;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Opt-in integration tests; never use the application's configured database. */
class MealPlanConcurrencyTest extends TestCase
{
    private ?PDO $server = null;
    private ?string $ownedDatabase = null;
    private array $connection = [];

    protected function setUp(): void
    {
        parent::setUp();
        $path = getenv('PHASE2_MYSQL_TEST_CONFIG');
        if (! $path) {
            $this->markTestSkipped('Set PHASE2_MYSQL_TEST_CONFIG to an explicitly isolated MySQL/InnoDB instance configuration.');
        }
        $settings = json_decode(ltrim(file_get_contents($path), "\xEF\xBB\xBF"), true, flags: JSON_THROW_ON_ERROR);
        $tmp = str_replace('\\', '/', realpath(base_path('../tmp'))).'/phase2-';
        $expected = str_replace('\\', '/', realpath($settings['dataDirectory']));
        $this->assertStringStartsWith(strtolower($tmp), strtolower($expected), 'Only a workspace-local Phase 2 test instance is allowed.');
        $this->assertSame('127.0.0.1', $settings['host']);
        $this->assertNotSame(3306, (int) $settings['port'], 'Do not connect to the normal application database port.');
        $this->server = new PDO('mysql:host=127.0.0.1;port='.(int) $settings['port'], $settings['username'], $settings['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $actual = rtrim(str_replace('\\', '/', $this->server->query('SELECT @@datadir')->fetchColumn()), '/');
        $this->assertSame(strtolower($expected), strtolower($actual), 'The connected server must own the exact isolated data directory.');

        $database = 'campus_finance_phase2_test_'.strtolower(Str::random(12));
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
                if (preg_match('/\Acampus_finance_phase2_test_[a-z0-9]+\z/', $this->ownedDatabase)) {
                    $this->server?->exec('DROP DATABASE `'.$this->ownedDatabase.'`');
                }
            }
        } finally {
            $this->server = null;
            parent::tearDown();
        }
    }

    private function studentAndPlan(string $balance = '1000.00', string $price = '500.25'): array
    {
        $student = User::factory()->create(['role' => 'student']);
        $wallet = Wallet::query()->create(['user_id' => $student->id, 'balance' => $balance]);
        $plan = MealPlan::query()->create(['id' => 'WEEKLY', 'name' => 'Weekly', 'price' => $price, 'duration_days' => 7, 'meals_included' => 5, 'available' => true]);

        return [$student, $wallet, $plan];
    }

    private function runTogether(User $student, array $jobs): array
    {
        $directory = base_path('../tmp/phase2-workers/'.$this->ownedDatabase);
        mkdir($directory, recursive: true);
        $processes = [];
        DB::beginTransaction();
        User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
        try {
            foreach ($jobs as $index => $job) {
                $path = $directory.'/'.$index.'.json';
                file_put_contents($path, json_encode(['connection' => $this->connection, 'studentId' => $student->id, ...$job], JSON_THROW_ON_ERROR));
                $process = new Process([PHP_BINARY, base_path('tests/Support/meal-payment-worker.php'), $path], base_path());
                $process->setTimeout(30);
                $process->start();
                $processes[] = $process;
            }
            foreach ($processes as $process) {
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'READY:')), $process->getErrorOutput());
            }
            // Both independent connections are started while the same student row is held.
            usleep(200000);
            foreach ($processes as $process) {
                $this->assertTrue($process->isRunning());
                $this->assertStringNotContainsString('RESULT:', $process->getOutput(), 'A payment must wait for the student row lock.');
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

    public function test_concurrent_duplicate_requests_share_one_subscription_and_one_debit(): void
    {
        [$student, $wallet, $plan] = $this->studentAndPlan();
        $key = (string) Str::uuid();
        $job = ['operation' => 'meal', 'planId' => $plan->id, 'key' => $key];
        $results = $this->runTogether($student, [$job, $job]);
        $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
        $this->assertSame($results[0]['id'], $results[1]['id']);
        $replays = array_column($results, 'replayed');
        sort($replays);
        $this->assertSame([false, true], $replays);
        $this->assertSame('499.75', $wallet->fresh()->balance);
        $this->assertDatabaseCount('meal_subscriptions', 1);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_concurrent_different_keys_cannot_create_two_active_subscriptions(): void
    {
        [$student, $wallet, $plan] = $this->studentAndPlan('1500.00');
        $results = $this->runTogether($student, [
            ['operation' => 'meal', 'planId' => $plan->id, 'key' => (string) Str::uuid()],
            ['operation' => 'meal', 'planId' => $plan->id, 'key' => (string) Str::uuid()],
        ]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['conflict', 'ok'], $statuses);
        $this->assertSame('999.75', $wallet->fresh()->balance);
        $this->assertDatabaseCount('meal_subscriptions', 1);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }

    public function test_concurrent_order_and_meal_plan_cannot_overspend_one_wallet(): void
    {
        [$student, $wallet, $plan] = $this->studentAndPlan('1000.00', '600.00');
        $item = FoodItem::query()->create(['name' => 'Lunch', 'category' => 'Meals', 'price' => '600.00', 'available' => true]);
        $results = $this->runTogether($student, [
            ['operation' => 'meal', 'planId' => $plan->id, 'key' => (string) Str::uuid()],
            ['operation' => 'order', 'foodItemId' => $item->id, 'key' => (string) Str::uuid()],
        ]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['insufficient', 'ok'], $statuses);
        $this->assertSame('400.00', $wallet->fresh()->balance);
        $this->assertDatabaseCount('wallet_transactions', 1);
        $this->assertSame(1, DB::table('meal_subscriptions')->count() + DB::table('food_orders')->count());
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_concurrent_affordable_order_and_plan_preserve_both_debits(): void
    {
        [$student, $wallet, $plan] = $this->studentAndPlan('2000.00');
        $item = FoodItem::query()->create(['name' => 'Juice', 'category' => 'Drinks', 'price' => '85.10', 'available' => true]);
        $results = $this->runTogether($student, [
            ['operation' => 'meal', 'planId' => $plan->id, 'key' => (string) Str::uuid()],
            ['operation' => 'order', 'foodItemId' => $item->id, 'key' => (string) Str::uuid()],
        ]);
        $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
        $this->assertSame('1414.65', $wallet->fresh()->balance);
        $this->assertDatabaseCount('wallet_transactions', 2);
        $this->assertDatabaseCount('meal_subscriptions', 1);
        $this->assertDatabaseCount('food_orders', 1);
    }

    public function test_replay_uses_the_canonical_database_plan_identity(): void
    {
        [$student, $wallet, $plan] = $this->studentAndPlan();
        $service = app(\App\Services\MealPlanService::class);
        $key = (string) Str::uuid();
        // MySQL's configured collation accepts this ID as the same catalog row.
        $first = $service->subscribe($student, strtolower($plan->id), $key);
        $replay = $service->subscribe($student, strtolower($plan->id), $key);
        $this->assertSame($first['subscription']->id, $replay['subscription']->id);
        $this->assertTrue($replay['replayed']);
        $this->assertSame('499.75', $wallet->fresh()->balance);
        $this->assertDatabaseCount('wallet_transactions', 1);
    }
}
