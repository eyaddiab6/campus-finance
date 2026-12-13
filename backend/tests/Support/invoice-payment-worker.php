<?php

use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$job = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
if (! preg_match('/\Acampus_finance_phase4_test_[a-z0-9]+\z/', $job['connection']['database'])) {
    throw new RuntimeException('Worker refused an unrelated database.');
}
config(['database.default' => 'mysql', 'database.connections.mysql' => $job['connection']]);
DB::purge('mysql');
echo 'READY:'.DB::connection()->getPdo()->query('SELECT CONNECTION_ID()')->fetchColumn().PHP_EOL;
fflush(STDOUT);
try {
    $actor = User::query()->findOrFail($job['actorId']);
    $invoice = Invoice::query()->findOrFail($job['invoiceId']);
    $service = app(InvoiceService::class);
    if ($job['operation'] === 'cancel') {
        $record = $service->cancel($actor, $invoice);
        $result = ['status' => 'ok', 'id' => $record->id];
    } elseif ($job['operation'] === 'update') {
        $record = $service->update($invoice, ['amount' => '500.25']);
        $result = ['status' => 'ok', 'id' => $record->id];
    } else {
        $response = $service->pay($actor, $invoice, $job['data'] ?? ['method' => 'demo-manual'], $job['key']);
        $result = ['status' => 'ok', 'id' => $response['payment']->id, 'replayed' => $response['replayed']];
    }
} catch (DomainException|UniqueConstraintViolationException) {
    $result = ['status' => 'conflict'];
} catch (Throwable $exception) {
    echo 'RESULT:'.json_encode(['status' => 'error', 'exception' => $exception::class, 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(1);
}
echo 'RESULT:'.json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
