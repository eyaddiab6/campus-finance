<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CafeteriaSalesController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\DepartmentFinanceController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\FoodItemController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\InvoicePaymentController;
use App\Http\Controllers\Api\MealPlanController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PayrollController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\WalletController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware(['guest.api', 'throttle:auth-login']);
    Route::post('auth/register', [AuthController::class, 'register'])->middleware(['guest.api', 'throttle:auth-register']);
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('auth/user', [AuthController::class, 'current']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('profile', [AuthController::class, 'current']);
        Route::patch('profile', [AuthController::class, 'updateProfile']);
        Route::delete('profile', [AuthController::class, 'destroyProfile'])->middleware(['role:student', 'throttle:6,1']);
        Route::get('orders', [OrderController::class, 'index']);
        Route::get('orders/summary', [OrderController::class, 'summary'])->middleware('role:student,cafeteria-staff,admin');
        Route::patch('orders/{foodOrder}/status', [OrderController::class, 'updateStatus'])->middleware('role:cafeteria-staff,admin');
        Route::get('food-items', [FoodItemController::class, 'index'])->middleware('role:student,admin,cafeteria-staff');
        Route::get('cafeteria/sales', [CafeteriaSalesController::class, 'index'])->middleware('role:accounting,admin');
        Route::get('invoices', [InvoiceController::class, 'index'])->middleware('role:student,accounting,admin');
        Route::middleware('role:student,accounting,admin')->group(function (): void {
            Route::get('invoices/summary', [InvoiceController::class, 'summary']);
            Route::get('invoices/{invoice}', [InvoiceController::class, 'show']);
            Route::get('payments', [InvoicePaymentController::class, 'index']);
        });
        Route::middleware('role:accounting,admin')->group(function (): void {
            Route::get('students', [StudentController::class, 'index']);
            Route::post('invoices', [InvoiceController::class, 'store']);
            Route::patch('invoices/{invoice}', [InvoiceController::class, 'update']);
            Route::put('invoices/{invoice}', [InvoiceController::class, 'update']);
            Route::post('invoices/{invoice}/cancel', [InvoiceController::class, 'cancel']);
            Route::post('invoices/{invoice}/payments', [InvoicePaymentController::class, 'store']);
        });
        Route::middleware('role:accounting,admin')->group(function (): void {
            Route::apiResource('departments', DepartmentController::class)->except('destroy');
            Route::apiResource('employees', EmployeeController::class);
            Route::get('payroll/summary', [PayrollController::class, 'summary']);
            Route::get('payroll/report', [PayrollController::class, 'report']);
            Route::apiResource('payroll-records', PayrollController::class)->only(['index', 'show', 'store']);
            Route::post('payroll-records/{payrollRecord}/pay', [PayrollController::class, 'pay']);
            Route::get('departments/{department}/summary', [DepartmentFinanceController::class, 'summary']);
            Route::get('departments/{department}/report', [DepartmentFinanceController::class, 'report']);
            Route::get('departments/{department}/records', [DepartmentFinanceController::class, 'index']);
            Route::post('departments/{department}/records', [DepartmentFinanceController::class, 'store']);
            Route::delete('departments/{department}/records/{financialRecord}', [DepartmentFinanceController::class, 'destroy']);
        });
        Route::middleware('role:student')->group(function (): void {
            Route::get('wallet', [WalletController::class, 'show']);
            Route::post('wallet/top-ups', [WalletController::class, 'topUp']);
            Route::get('wallet/transactions', [WalletController::class, 'transactions']);
            Route::get('cart', [CartController::class, 'show']);
            Route::post('cart/items/{foodItem}', [CartController::class, 'add']);
            Route::put('cart/items/{foodItem}', [CartController::class, 'put']);
            Route::delete('cart/items/{foodItem}', [CartController::class, 'remove']);
            Route::post('orders/checkout', [OrderController::class, 'checkout']);
            Route::get('meal-plans', [MealPlanController::class, 'index']);
            Route::get('meal-subscriptions', [MealPlanController::class, 'subscriptions']);
            Route::post('meal-plans/{mealPlan}/subscribe', [MealPlanController::class, 'subscribe']);
            Route::delete('meal-subscriptions/{subscription}', [MealPlanController::class, 'cancel']);
        });
        Route::middleware('role:admin')->group(function (): void {
            Route::post('food-items', [FoodItemController::class, 'store']);
            Route::put('food-items/{foodItem}', [FoodItemController::class, 'update']);
            Route::delete('food-items/{foodItem}', [FoodItemController::class, 'destroy']);
        });
    });
});
