<?php

use App\Http\Controllers\Api\Admin\CategoryController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\OrderController;
use App\Http\Controllers\Api\Admin\OrderInvoiceController;
use App\Http\Controllers\Api\Admin\ProductController;
use App\Http\Controllers\Api\Admin\StockAlertController;
use App\Http\Controllers\Api\Admin\StockMovementController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CatalogPdfController;
use Illuminate\Support\Facades\Route;

/*
| Semua route di sini otomatis berawalan /api.
| Publik: katalog. Admin: wajib token Bearer Sanctum (auth:sanctum).
*/

Route::prefix('auth')->name('auth.')->group(function () {
    // Maksimal 5 percobaan login per menit untuk mencegah brute force.
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1')->name('password.email');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1')->name('password.update');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('me', [AuthController::class, 'me'])->name('me');
    });
});

Route::prefix('catalog')->name('catalog.')->controller(CatalogController::class)->group(function () {
    Route::get('products', 'products')->name('products.index');
    // Didaftarkan sebelum products/{slug} agar tidak tertangkap sebagai slug.
    Route::get('products/best-sellers', 'bestSellers')->name('products.best-sellers');
    Route::get('products/{slug}', 'product')->name('products.show');
    Route::get('categories', 'categories')->name('categories.index');
});

// Katalog PDF (buku A4). Dibatasi karena pencetakan pertama setelah data berubah cukup berat.
Route::get('catalog/pdf', CatalogPdfController::class)->middleware('throttle:10,1')->name('catalog.pdf');

Route::prefix('admin')->name('admin.')->middleware('auth:sanctum')->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('stock-alerts', StockAlertController::class)->name('stock-alerts');
    Route::apiResource('categories', CategoryController::class);
    // Route aksi massal didaftarkan sebelum apiResource agar tidak tertangkap sebagai {product}.
    Route::patch('products/bulk-status', [ProductController::class, 'bulkUpdateStatus'])->name('products.bulk-status');
    Route::post('products/bulk-delete', [ProductController::class, 'bulkDestroy'])->name('products.bulk-delete');
    Route::patch('products/{product}/status', [ProductController::class, 'updateStatus'])->name('products.status');
    Route::get('products/{product}/stock-movements', [StockMovementController::class, 'index'])->name('products.stock-movements.index');
    Route::post('products/{product}/stock-movements', [StockMovementController::class, 'store'])->name('products.stock-movements.store');
    Route::apiResource('products', ProductController::class);
    // Pesanan tidak dihapus; pesanan yang tidak jadi cukup dibatalkan agar riwayatnya tetap ada.
    Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
    Route::get('orders/{order}/invoice', OrderInvoiceController::class)->middleware('throttle:20,1')->name('orders.invoice');
    Route::apiResource('orders', OrderController::class)->except('destroy');
});
