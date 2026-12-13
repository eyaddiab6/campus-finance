<?php

use App\Exceptions\InsufficientWalletBalance;
use App\Models\User;
use App\Services\MealPlanService;
use App\Services\OrderService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$job = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
if (! preg_match('/\Acampus_finance_phase2_test_[a-z0-9]+\z/', $job['connection']['database'])) {
    throw new RuntimeException('Worker refused an unrelated database.');
}
config(['database.default' => 'mysql', 'database.connections.mysql' => $job['connection']]);
DB::purge('mysql');
echo 'READY:'.DB::connection()->getPdo()->query('SELECT CONNECTION_ID()')->fetchColumn().PHP_EOL;
fflush(STDOUT);
try {
    $student = User::query()->findOrFail($job['studentId']);
    if ($job['operation'] === 'meal') {
        $result = app(MealPlanService::class)->subscribe($student, $job['planId'], $job['key']);
        $output = ['status' => 'ok', 'id' => $result['subscription']->id, 'replayed' => $result['replayed']];
    } else {
        $result = app(OrderService::class)->checkout($student, [$job['foodItemId'] => 1], $job['key']);
        $output = ['status' => 'ok', 'id' => $result['order']->id, 'replayed' => $result['replayed']];
    }
} catch (InsufficientWalletBalance) {
    $output = ['status' => 'insufficient'];
} catch (DomainException) {
    $output = ['status' => 'conflict'];
} catch (Throwable $exception) {
    echo 'RESULT:'.json_encode(['status' => 'error', 'exception' => $exception::class, 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(1);
}
echo 'RESULT:'.json_encode($output, JSON_THROW_ON_ERROR).PHP_EOL;
