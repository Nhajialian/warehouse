<?php

use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ReservationController;
use App\Http\Controllers\Api\V1\StockController;
use Illuminate\Support\Facades\Route;

/*
| مسیرهای API برای سایت فروشگاهی.
| همه مسیرهای این فایل خودکار با /api شروع می‌شوند، پس آدرس کامل می‌شود /api/v1/...
|
| middlewareها به ترتیب اجرا می‌شوند:
|   api.json   ← پاسخ JSON خوانا (فارسی به‌صورت فارسی)
|   api.log    ← ثبت هر درخواست در جدول api_logs (حتی درخواست‌های رد شده)
|   api.client ← بررسی توکن فروشگاه
|   throttle   ← حداکثر ۶۰ درخواست در دقیقه
*/
Route::prefix('v1')
    ->middleware(['api.json', 'api.log', 'api.client', 'throttle:60,1'])
    ->group(function () {
        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/products/{sku}', [ProductController::class, 'show']);

        Route::post('/stock/check', [StockController::class, 'check']);

        Route::post('/reservations', [ReservationController::class, 'store']);
        Route::get('/reservations/{id}', [ReservationController::class, 'show'])->whereNumber('id');
        Route::post('/reservations/{id}/finalize', [ReservationController::class, 'finalize'])->whereNumber('id');
        Route::post('/reservations/{id}/release', [ReservationController::class, 'release'])->whereNumber('id');
    });