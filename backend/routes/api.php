<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\PayrollRecordController;
use App\Http\Controllers\Api\FinancialRecordController;
use App\Http\Controllers\Api\FoodOrderController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Employees
Route::apiResource('employees', EmployeeController::class);

// Payroll
Route::get('/payroll-records/report/{year}/{month}', [
    PayrollRecordController::class,
    'report'
]);

Route::apiResource('payroll-records', PayrollRecordController::class);

// Department Budget
Route::get('/financial-records/summary/{year}/{month}', [
    FinancialRecordController::class,
    'summary'
]);

Route::apiResource('financial-records', FinancialRecordController::class);

// Cafeteria Orders
Route::get('/food-orders', [FoodOrderController::class, 'index']);
Route::post('/food-orders', [FoodOrderController::class, 'store']);
Route::get('/food-orders/{foodOrder}', [FoodOrderController::class, 'show']);
Route::patch('/food-orders/{foodOrder}/status', [
    FoodOrderController::class,
    'updateStatus'
]);
