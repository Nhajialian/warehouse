<?php

use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ReservationController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\BaleWebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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

        Route::get('/categories', [CategoryController::class, 'index']);

        Route::post('/stock/check', [StockController::class, 'check']);

        Route::post('/reservations', [ReservationController::class, 'store']);
        Route::get('/reservations/{id}', [ReservationController::class, 'show'])->whereNumber('id');
        Route::post('/reservations/{id}/finalize', [ReservationController::class, 'finalize'])->whereNumber('id');
        Route::post('/reservations/{id}/release', [ReservationController::class, 'release'])->whereNumber('id');
    });

/*
| وب‌هوک بات بله (نوآوری): بله پیام‌ها و دکمه‌های مدیر انبار را به این آدرس می‌فرستد.
| آدرس کامل: POST /api/bale/webhook/{BALE_WEBHOOK_SECRET}
*/
Route::post('/bale/webhook/{secret}', BaleWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('bale.webhook');

/*
| فروشگاه آزمایشی (فقط روی لپ‌تاپ؛ روی هاست وجود ندارد)
| به جای وب‌هوک واقعی فروشگاه، رویدادها را می‌گیرد و در storage/logs/laravel.log می‌نویسد.
| آدرس: POST /api/mock-store/events  ـ  توکن: mock-store-token
*/
if (app()->environment('local')) {
    Route::post('/mock-store/events', function (Request $request) {
        if ($request->bearerToken() !== 'mock-store-token') {
            return response()->json(['message' => 'unauthorized'], 401);
        }

        Log::info('فروشگاه آزمایشی رویداد گرفت', $request->all());

        return response()->json(['received' => true]);
    });
}