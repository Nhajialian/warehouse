<?php

use App\Http\Controllers\Api\V1\App\AuthController as AppAuthController;
use App\Http\Controllers\Api\V1\App\DocumentController as AppDocumentController;
use App\Http\Controllers\Api\V1\App\ProductController as AppProductController;
use App\Http\Controllers\Api\V1\App\ProductImageController as AppProductImageController;
use App\Http\Controllers\Api\V1\App\CategoryController as AppCategoryController;
use App\Http\Controllers\Api\V1\App\UnitController as AppUnitController;
use App\Http\Controllers\Api\V1\App\MovementController as AppMovementController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ReservationController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\Api\V1\StoreStatusController;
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

        // فروشگاه اعلام می‌کند کالا/دسته را در سایت خودش فعال یا غیرفعال کرده (فقط اطلاع‌رسانی به انبار)
        Route::patch('/products/{sku}/store-status', [StoreStatusController::class, 'product']);
        Route::patch('/categories/{id}/store-status', [StoreStatusController::class, 'category'])->whereNumber('id');

        Route::post('/stock/check', [StockController::class, 'check']);

        Route::post('/reservations', [ReservationController::class, 'store']);
        Route::get('/reservations/{id}', [ReservationController::class, 'show'])->whereNumber('id');
        Route::post('/reservations/{id}/finalize', [ReservationController::class, 'finalize'])->whereNumber('id');
        Route::post('/reservations/{id}/release', [ReservationController::class, 'release'])->whereNumber('id');
    });

/*
| مسیرهای API برای اپ کاربران پنل (ورود با ایمیل و رمز، ثبت و تأیید سند).
| آدرس کامل: /api/v1/app/...   ← با توکن شخصی کاربر (نه توکن فروشگاه)
|
|   login   ← حداکثر ۵ تلاش در دقیقه برای هر IP
|   api.user ← بررسی توکن شخصی و فعال بودن کاربر
|   role    ← همان نقش‌های پنل: اپراتور و مدیر انبار ثبت می‌کنند، فقط مدیر انبار تأیید یا رد می‌کند
*/
Route::prefix('v1/app')->middleware(['api.json', 'api.log'])->group(function () {
    Route::post('/auth/login', [AppAuthController::class, 'login'])->middleware('throttle:5,1');

    Route::middleware(['api.user', 'throttle:120,1'])->group(function () {
        Route::get('/auth/me', [AppAuthController::class, 'me']);
        Route::post('/auth/logout', [AppAuthController::class, 'logout']);
        Route::post('/auth/change-password', [AppAuthController::class, 'changePassword'])->middleware('throttle:5,1');

        Route::middleware('role:warehouse_manager,warehouse_operator')->group(function () {
            Route::get('/products', [AppProductController::class, 'index']);
            Route::get('/categories', [AppCategoryController::class, 'index']);
            Route::get('/movements', [AppMovementController::class, 'index']);
            Route::get('/document-types', [AppDocumentController::class, 'types']);
            Route::get('/documents', [AppDocumentController::class, 'index']);
            Route::get('/documents/{document}', [AppDocumentController::class, 'show'])->whereNumber('document');
            Route::post('/documents', [AppDocumentController::class, 'store']);
        });

        Route::middleware('role:warehouse_manager')->group(function () {
            // شناسه و کد کالا را در کنترلر می‌خوانیم تا مجوز نقش پیش از جستجوی رکورد بررسی شود.
            Route::get('/units', [AppUnitController::class, 'index']);
            Route::post('/categories', [AppCategoryController::class, 'store']);
            Route::put('/categories/{category}', [AppCategoryController::class, 'update'])->whereNumber('category');
            Route::patch('/categories/{category}', [AppCategoryController::class, 'update'])->whereNumber('category');
            Route::post('/products', [AppProductController::class, 'store']);
            Route::put('/products/{sku}', [AppProductController::class, 'update']);
            Route::patch('/products/{sku}', [AppProductController::class, 'update']);
            Route::post('/products/{sku}/image', AppProductImageController::class);

            Route::post('/documents/{document}/approve', [AppDocumentController::class, 'approve'])->whereNumber('document');
            Route::post('/documents/{document}/reject', [AppDocumentController::class, 'reject'])->whereNumber('document');
        });
    });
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