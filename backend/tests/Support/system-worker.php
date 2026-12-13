<?php

use App\Exceptions\InsufficientWalletBalance;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\PayrollRecord;
use App\Models\User;
use App\Services\DepartmentFinanceService;
use App\Services\InvoiceService;
use App\Services\MealPlanService;
use App\Services\OrderService;
use App\Services\PayrollService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$job = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
if (! preg_match('/\Acampus_finance_phase5_test_[a-f0-9]{16}\z/', $job['connection']['database']) || $job['connection']['host'] !== '127.0.0.1' || (int) $job['connection']['port'] === 3306) {
    throw new RuntimeException('Refusing unrelated database');
}
if (! preg_match('/\Acampus_finance_phase5_guard_[a-f0-9]{32}\z/', $job['guard']['database'])) {
    throw new RuntimeException('Invalid ownership marker');
}
config(['database.default' => 'mysql', 'database.connections.mysql' => $job['connection']]);
DB::purge('mysql');
$pdo = DB::connection()->getPdo();
if ($pdo->query('SELECT @@server_uuid')->fetchColumn() !== $job['guard']['uuid'] || $pdo->query('SELECT token_hash FROM `'.$job['guard']['database'].'`.ownership')->fetchColumn() !== $job['guard']['hash']) {
    throw new RuntimeException('Wrong owned server');
}
echo 'READY:'.$pdo->query('SELECT CONNECTION_ID()')->fetchColumn().PHP_EOL;
fflush(STDOUT);
try {
    if ($job['operation'] === 'meal') {
        $r = app(MealPlanService::class)->subscribe(User::findOrFail($job['studentId']), $job['planId'], $job['key']);
        $id = $r['subscription']->id;
    } elseif ($job['operation'] === 'checkout') {
        $r = app(OrderService::class)->checkout(User::findOrFail($job['studentId']), [$job['foodId'] => 1], $job['key']);
        $id = $r['order']->id;
    } elseif ($job['operation'] === 'invoice') {
        $r = app(InvoiceService::class)->pay(User::findOrFail($job['actorId']), Invoice::findOrFail($job['invoiceId']), ['method' => 'cash'], $job['key']);
        $id = $r['payment']->id;
    } elseif ($job['operation'] === 'salary') {
        $id = app(PayrollService::class)->pay(User::findOrFail($job['actorId']), PayrollRecord::findOrFail($job['salaryId']))->id;
    } else {
        $r = app(DepartmentFinanceService::class)->record(User::findOrFail($job['actorId']), Department::findOrFail($job['departmentId']), ['kind' => 'expense', 'category' => 'Supplies', 'amount' => '7.00', 'date' => today()->toDateString(), 'description' => 'Race expense'], $job['key']);
        $id = $r['record']->id;
    }
    $result = ['status' => 'ok', 'id' => $id];
} catch (InsufficientWalletBalance) {
    $result = ['status' => 'insufficient'];
} catch (DomainException|UniqueConstraintViolationException) {
    $result = ['status' => 'conflict'];
} catch (Throwable $exception) {
    echo 'RESULT:'.json_encode(['status' => 'error', 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(1);
}
echo 'RESULT:'.json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
