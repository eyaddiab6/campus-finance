<?php

use App\Models\Department;
use App\Models\FinancialRecord;
use App\Models\PayrollRecord;
use App\Models\User;
use App\Services\DepartmentFinanceService;
use App\Services\PayrollService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$job = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
if (! preg_match('/\Acampus_finance_phase3_test_[a-z0-9]+\z/', $job['connection']['database'])) {
    throw new RuntimeException('Worker refused an unrelated database.');
}
config(['database.default' => 'mysql', 'database.connections.mysql' => $job['connection']]);
DB::purge('mysql');
echo 'READY:'.DB::connection()->getPdo()->query('SELECT CONNECTION_ID()')->fetchColumn().PHP_EOL;
fflush(STDOUT);
try {
    $actor = User::query()->findOrFail($job['actorId']);
    if ($job['operation'] === 'generate') {
        $result = app(PayrollService::class)->generate($actor, $job['data'], $job['key']);
        $output = ['status' => 'ok', 'id' => $result['record']->id, 'replayed' => $result['replayed']];
    } elseif ($job['operation'] === 'pay') {
        $record = app(PayrollService::class)->pay($actor, PayrollRecord::query()->findOrFail($job['recordId']));
        $output = ['status' => 'ok', 'id' => $record->id];
    } elseif ($job['operation'] === 'void') {
        app(DepartmentFinanceService::class)->void($actor, Department::query()->findOrFail($job['departmentId']), FinancialRecord::query()->findOrFail($job['recordId']));
        $output = ['status' => 'ok'];
    } else {
        $result = app(DepartmentFinanceService::class)->record($actor, Department::query()->findOrFail($job['departmentId']), $job['data'], $job['key']);
        $output = ['status' => 'ok', 'id' => $result['record']->id, 'replayed' => $result['replayed']];
    }
} catch (DomainException) {
    $output = ['status' => 'conflict'];
} catch (Throwable $exception) {
    echo 'RESULT:'.json_encode(['status' => 'error', 'exception' => $exception::class, 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(1);
}
echo 'RESULT:'.json_encode($output, JSON_THROW_ON_ERROR).PHP_EOL;
