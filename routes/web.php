<?php
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentApprovalController;
use App\Http\Controllers\MovementController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CountController;
use App\Http\Controllers\ApiClientController;
use App\Http\Controllers\ApiLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\StockAlertController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

// فقط برای کسانی که وارد نشده‌اند
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    // حداکثر ۵ تلاش در دقیقه (جلوگیری از حدس زدن رمز)
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
});

// فقط برای کاربران واردشده و فعال (کاربری که غیرفعال شود همان لحظه بیرون می‌رود)
Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // تغییر رمز عبور توسط خود کاربر
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password', [PasswordController::class, 'update'])->name('password.update');

    // داشبورد: هر نقش نسخه مخصوص خودش را می‌بیند
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
        // دسته‌بندی‌ها: فقط مدیر انبار)
    Route::middleware('role:warehouse_manager')->group(function () {
        // فهرست، فرم جدید، ذخیره، فرم ویرایش، ذخیره تغییرات (نمایش تکی و حذف نداریم)
        Route::resource('categories', CategoryController::class)->except(['show', 'destroy']);

        // روشن/خاموش کردن نمایش دسته در فروشگاه
        Route::patch('/categories/{category}/toggle', [CategoryController::class, 'toggle'])->name('categories.toggle');
        
        // ایجاد و ویرایش کالا فقط برای مدیر انبار
        Route::resource('products', ProductController::class)->only(['create', 'store', 'edit', 'update']);
        
        Route::get('/documents/approval-settings', [DocumentApprovalController::class, 'edit'])->name('documents.approval.edit');
        Route::put('/documents/approval-settings', [DocumentApprovalController::class, 'update'])->name('documents.approval.update');

        // تأیید و رد اسناد فقط با مدیر انبار
        Route::post('/documents/{document}/approve', [DocumentController::class, 'approve'])->name('documents.approve');
        Route::post('/documents/{document}/reject', [DocumentController::class, 'reject'])->name('documents.reject');
        
        // رزروها: فقط نظارت مدیر انبار (تغییر رزرو فقط از راه API)
        Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
        Route::get('/reservations/{reservation}', [ReservationController::class, 'show'])->whereNumber('reservation')->name('reservations.show');
        
        // گزارش‌ها (پیش‌بینی اتمام، گردش، پرگردش و کم‌گردش، مغایرت و…)
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');

        // نوآوری: هشدارهای تأمین موجودی و اتصال حساب به بات بله
        Route::get('/alerts', [StockAlertController::class, 'index'])->name('alerts.index');
        Route::post('/alerts/bale-code', [StockAlertController::class, 'createLinkCode'])->name('alerts.bale-code');
        Route::delete('/alerts/bale', [StockAlertController::class, 'unlink'])->name('alerts.bale-unlink');
    });
        // کالاها: مدیر انبار و اپراتور هر دو فهرست و جزئیات را می‌بینند
    Route::middleware('role:warehouse_manager,warehouse_operator')->group(function () {
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/{product}', [ProductController::class, 'show'])->whereNumber('product')->name('products.show');
        
        // اسناد ورود و خروج: مدیر همه را می‌بیند، اپراتور فقط اسناد خودش را
        Route::get('/documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::get('/documents/create', [DocumentController::class, 'create'])->name('documents.create');
        Route::post('/documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::get('/documents/{document}', [DocumentController::class, 'show'])->whereNumber('document')->name('documents.show');
        
        // موجودی انبار و دفتر گردش موجودی (فقط خواندنی)
        Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
        Route::get('/movements', [MovementController::class, 'index'])->name('movements.index');
        
        // شمارش موجودی: ثبت عدد واقعی قفسه و ساخت سند اصلاح برای مغایرت‌ها
        Route::get('/counts/create', [CountController::class, 'create'])->name('counts.create');
        Route::post('/counts', [CountController::class, 'store'])->name('counts.store');
    });

    // مدیر سیستم: کاربران (حذف نداریم؛ غیرفعال‌سازی داریم)، سامانه‌های متصل و لاگ API
    Route::middleware('role:system_admin')->group(function () {
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::patch('/users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle');
        Route::put('/users/{user}/password', [UserController::class, 'resetPassword'])->name('users.password');

        // سامانه‌های متصل (فروشگاه‌ها): توکن API، وب‌هوک، قطع و وصل دسترسی
        Route::resource('api-clients', ApiClientController::class)->except(['show', 'destroy']);
        Route::post('/api-clients/{api_client}/token', [ApiClientController::class, 'regenerateToken'])->name('api-clients.token');
        Route::patch('/api-clients/{api_client}/toggle', [ApiClientController::class, 'toggle'])->name('api-clients.toggle');
        Route::post('/api-clients/{api_client}/retry', [ApiClientController::class, 'retryFailed'])->name('api-clients.retry');

        // لاگ درخواست‌های API (فقط خواندنی)
        Route::get('/api-logs', [ApiLogController::class, 'index'])->name('api-logs.index');
    });
});