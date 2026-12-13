<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentFinanceMigrationTest extends TestCase
{
    public function test_additive_up_down_preserves_legacy_invoices_without_inventing_receipts(): void
    {
        // Dedicated new in-memory connection: never use an application/test-server database.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $student = User::factory()->create(['role' => 'student']);
        $invoice = Invoice::query()->create(['id' => (string) Str::uuid(), 'student_id' => $student->id, 'type' => 'tuition', 'description' => 'Legacy paid invoice', 'amount' => '100.25', 'due_date' => '2020-01-01', 'status' => 'paid']);
        $migration = require database_path('migrations/2026_12_12_000003_add_student_finance_payment_ledger.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable('invoice_payments'));
        $this->assertSame('paid', DB::table('invoices')->where('id', $invoice->id)->value('status'));
        $migration->up();
        $this->assertSame('100.25', $invoice->fresh()->amount);
        $this->assertNull($invoice->fresh()->creation_key);
        $this->assertSame(0, DB::table('invoice_payments')->count());
    }
}
