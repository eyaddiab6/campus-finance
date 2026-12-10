<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CafeteriaSalesController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\FoodItemController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\MealPlanController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\WalletController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('guest');
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('guest');
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('auth/user', [AuthController::class, 'current']);
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('orders', [OrderController::class, 'index']);
        Route::patch('orders/{foodOrder}/status', [OrderController::class, 'updateStatus'])->middleware('role:cafeteria-staff,admin');
        Route::get('food-items', [FoodItemController::class, 'index'])->middleware('role:student,admin,cafeteria-staff');
        Route::get('cafeteria/sales', [CafeteriaSalesController::class, 'index'])->middleware('role:accounting,admin');
        Route::get('invoices', [InvoiceController::class, 'index'])->middleware('role:student,accounting,admin');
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
