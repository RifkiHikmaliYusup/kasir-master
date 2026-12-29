<?php

use App\Http\Controllers\PosApiController;
use App\Http\Controllers\ProductApiController;
use App\Http\Controllers\AuthApiController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/token', [AuthApiController::class, 'token'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::delete('/auth/token', [AuthApiController::class, 'revoke']);
    Route::get('/pos/catalog', [PosApiController::class, 'catalog'])
        ->middleware(['role:Super Admin,Admin,Kasir', 'permission:pos.use']);
    Route::post('/pos/checkout', [PosApiController::class, 'checkout'])
        ->middleware(['role:Super Admin,Admin,Kasir', 'permission:sales.create']);
    Route::get('/dashboard', [PosApiController::class, 'dashboard'])
        ->middleware(['role:Super Admin,Admin', 'permission:dashboard.view']);

    Route::middleware(['role:Super Admin,Admin'])->group(function () {
        Route::get('/products', [ProductApiController::class, 'index'])
            ->middleware('permission:products.manage');
        Route::post('/products', [ProductApiController::class, 'store'])
            ->middleware('permission:products.manage');
        Route::put('/products/{product}', [ProductApiController::class, 'update'])
            ->middleware('permission:products.manage');
        Route::delete('/products/{product}', [ProductApiController::class, 'destroy'])
            ->middleware('permission:products.manage');
        Route::post('/products/{product}/stock', [ProductApiController::class, 'adjustStock'])
            ->middleware('permission:inventory.manage');
    });
});
