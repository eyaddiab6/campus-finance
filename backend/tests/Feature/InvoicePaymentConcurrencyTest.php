<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Opt-in integration tests; never use the application's configured database. */
class InvoicePaymentConcurrencyTest extends TestCase
{
    private ?PDO $server = null;

    private ?string $ownedDatabase = null;

    private array $connection = [];

    protected function setUp(): void
    {
        parent::setUp();
        $path = getenv('PHASE4_MYSQL_TEST_CONFIG');
        if (! $path) {
            $this->markTestSkipped('Set PHASE4_MYSQL_TEST_CONFIG to an explicitly isolated MySQL/InnoDB instance configuration.');
        }
        $settings = json_decode(ltrim(file_get_contents($path), "\xEF\xBB\xBF"), true, flags: JSON_THROW_ON_ERROR);
        $tmp = str_replace('\\', '/', realpath(base_path('../tmp'))).'/phase4-';
        $expected = str_replace('\\', '/', realpath($settings['dataDirectory']));
        $this->assertStringStartsWith(strtolower($tmp), strtolower($expected), 'Only a workspace-local Phase 4 test instance is allowed.');
        $this->assertSame('127.0.0.1', $settings['host']);
        $this->assertNotSame(3306, (int) $settings['port'], 'Do not connect to the normal application database port.');
        $this->server = new PDO('mysql:host=127.0.0.1;port='.(int) $settings['port'], $settings['username'], $settings['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $actual = rtrim(str_replace('\\', '/', $this->server->query('SELECT @@datadir')->fetchColumn()), '/');
        $this->assertSame(strtolower($expected), strtolower($actual), 'The connected server must own the exact isolated data directory.');

        $database = 'campus_finance_phase4_test_'.strtolower(Str::random(12));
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
                if (preg_match('/\Acampus_finance_phase4_test_[a-z0-9]+\z/', $this->ownedDatabase)) {
                    $this->server?->exec('DROP DATABASE `'.$this->ownedDatabase.'`');
                }
            }
        } finally {
            $this->server = null;
            parent::tearDown();
        }
    }

    private function runTogether(array $invoiceIds, array $jobs): array
    {
        $directory = base_path('../tmp/phase4-workers/'.$this->ownedDatabase);
        mkdir($directory, recursive: true);
        $processes = [];
        DB::beginTransaction();
        Invoice::query()->whereIn('id', $invoiceIds)->orderBy('id')->lockForUpdate()->get();
        try {
            foreach ($jobs as $index => $job) {
                $path = $directory.'/'.$index.'.json';
                file_put_contents($path, json_encode(['connection' => $this->connection, ...$job], JSON_THROW_ON_ERROR));
                $process = new Process([PHP_BINARY, base_path('tests/Support/invoice-payment-worker.php'), $path], base_path());
                $process->setTimeout(30);
                $process->start();
                $processes[] = $process;
            }
            foreach ($processes as $process) {
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'READY:')), $process->getErrorOutput());
            }
            // Both independent connections are started while the same invoice rows is held.
            usleep(200000);
            foreach ($processes as $process) {
                $this->assertTrue($process->isRunning());
                $this->assertStringNotContainsString('RESULT:', $process->getOutput(), 'A payment must wait for the invoice rows lock.');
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

    private function fixture(): array
    {
        $first = User::factory()->create(['role' => 'accounting']);
        $second = User::factory()->create(['role' => 'admin']);
        $student = User::factory()->create(['role' => 'student']);
        $invoice = Invoice::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'type' => 'tuition', 'description' => 'Tuition', 'amount' => '1000.25', 'due_date' => '2026-12-20', 'status' => 'unpaid']);

        return [$first, $second, $student, $invoice];
    }

    public function test_concurrent_same_key_returns_one_payment_and_the_original_receipt(): void
    {
        [$first, , , $invoice] = $this->fixture();
        $job = ['operation' => 'pay', 'actorId' => $first->id, 'invoiceId' => $invoice->id, 'key' => (string) Str::uuid()];
        $results = $this->runTogether([$invoice->id], [$job, $job]);
        $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
        $this->assertSame($results[0]['id'], $results[1]['id']);
        $replays = array_column($results, 'replayed');
        sort($replays);
        $this->assertSame([false, true], $replays);
        $this->assertDatabaseCount('invoice_payments', 1);
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function test_two_staff_members_with_different_keys_cannot_pay_an_invoice_twice(): void
    {
        [$first, $second, , $invoice] = $this->fixture();
        $job = ['operation' => 'pay', 'invoiceId' => $invoice->id];
        $results = $this->runTogether([$invoice->id], [[...$job, 'actorId' => $first->id, 'key' => (string) Str::uuid()], [...$job, 'actorId' => $second->id, 'key' => (string) Str::uuid()]]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['conflict', 'ok'], $statuses);
        $this->assertDatabaseCount('invoice_payments', 1);
        $this->assertSame('1000.25', InvoicePayment::query()->sole()->amount);
    }

    public function test_same_key_on_different_invoices_is_a_conflict_under_real_contention(): void
    {
        [$actor, , $student, $invoice] = $this->fixture();
        $other = $invoice->replicate();
        $other->id = (string) Str::uuid();
        $other->save();
        $job = ['operation' => 'pay', 'actorId' => $actor->id, 'key' => (string) Str::uuid()];
        $results = $this->runTogether([$invoice->id, $other->id], [[...$job, 'invoiceId' => $invoice->id], [...$job, 'invoiceId' => $other->id]]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['conflict', 'ok'], $statuses);
        $this->assertDatabaseCount('invoice_payments', 1);
        $this->assertSame(1, Invoice::query()->where('status', 'paid')->count());
    }

    public function test_payment_and_cancellation_cannot_both_succeed(): void
    {
        [$first, $second, , $invoice] = $this->fixture();
        $results = $this->runTogether([$invoice->id], [
            ['operation' => 'pay', 'actorId' => $first->id, 'invoiceId' => $invoice->id, 'key' => (string) Str::uuid()],
            ['operation' => 'cancel', 'actorId' => $second->id, 'invoiceId' => $invoice->id],
        ]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['conflict', 'ok'], $statuses);
        $this->assertContains($invoice->fresh()->status, ['paid', 'cancelled']);
        $this->assertDatabaseCount('invoice_payments', $invoice->fresh()->status === 'paid' ? 1 : 0);
    }

    public function test_payment_always_uses_the_authoritative_price_when_editing_concurrently(): void
    {
        [$first, $second, , $invoice] = $this->fixture();
        $results = $this->runTogether([$invoice->id], [
            ['operation' => 'pay', 'actorId' => $first->id, 'invoiceId' => $invoice->id, 'key' => (string) Str::uuid()],
            ['operation' => 'update', 'actorId' => $second->id, 'invoiceId' => $invoice->id],
        ]);
        $this->assertSame('ok', $results[0]['status']);
        $this->assertDatabaseCount('invoice_payments', 1);
        $this->assertSame($invoice->fresh()->amount, InvoicePayment::query()->sole()->amount);
        $this->assertContains(InvoicePayment::query()->sole()->amount, ['500.25', '1000.25']);
    }

    public function test_same_external_reference_on_different_invoices_is_not_posted_twice(): void
    {
        [$first, $second, , $invoice] = $this->fixture();
        $other = $invoice->replicate();
        $other->id = (string) Str::uuid();
        $other->save();
        $job = ['operation' => 'pay', 'data' => ['method' => 'bank-transfer', 'reference' => 'SAME-BANK-RECEIPT']];
        $results = $this->runTogether([$invoice->id, $other->id], [
            [...$job, 'actorId' => $first->id, 'invoiceId' => $invoice->id, 'key' => (string) Str::uuid()],
            [...$job, 'actorId' => $second->id, 'invoiceId' => $other->id, 'key' => (string) Str::uuid()],
        ]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame(['conflict', 'ok'], $statuses);
        $this->assertDatabaseCount('invoice_payments', 1);
        $this->assertSame(1, Invoice::query()->where('status', 'paid')->count());
    }
}
