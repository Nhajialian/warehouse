<?php

use App\Http\Controllers\Api\V1\ProductController;
use Illuminate\Support\Facades\Route;

/*
| مسیرهای API برای سایت فروشگاهی.
| همه مسیرهای این فایل خودکار با /api شروع می‌شوند، پس آدرس کامل می‌شود /api/v1/...
|
| middlewareها به ترتیب اجرا می‌شوند:
|   api.log    ← ثبت هر درخواست در جدول api_logs (حتی درخواست‌های رد شده)
|   api.client ← بررسی توکن فروشگاه
|   throttle   ← حداکثر ۶۰ درخواست در دقیقه
*/
Route::prefix('v1')
    ->middleware(['api.log', 'api.client', 'throttle:60,1'])
    ->group(function () {
        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/products/{sku}', [ProductController::class, 'show']);
    });