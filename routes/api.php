<?php

use App\Enums\ApiAbility;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\PurchaseOrderController;
use App\Http\Controllers\Api\V1\StockLevelController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\WarehouseController;
use Illuminate\Support\Facades\Route;

/*
| Public API v1, documented in docs/openapi.json (a test keeps both in sync).
| Every route needs a token with the listed ability; the member's role and the
| tenant scope still apply, so another company's record is always a 404.
*/

$ability = fn (ApiAbility $ability): string => 'abilities:'.$ability->value;

Route::prefix('v1')->name('api.v1.')->middleware(['auth:sanctum', 'throttle:api'])->group(function () use ($ability) {
    Route::middleware($ability(ApiAbility::CatalogRead))->group(function () {
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');
        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::get('/suppliers/{supplier}', [SupplierController::class, 'show'])->name('suppliers.show');
    });

    Route::middleware($ability(ApiAbility::StockRead))->group(function () {
        Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
        Route::get('/stock-levels', [StockLevelController::class, 'index'])->name('stock-levels.index');
    });

    Route::middleware($ability(ApiAbility::PurchasingRead))->group(function () {
        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
        Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
    });

    Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])
        ->middleware($ability(ApiAbility::PurchasingWrite))
        ->name('purchase-orders.store');
});
