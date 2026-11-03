<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PasswordController;
use Illuminate\Support\Facades\Route;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockReservation;

Route::get('/', fn () => redirect()->route('dashboard'));

// فقط برای کسانی که وارد نشده‌اند
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    // حداکثر ۵ تلاش در دقیقه (جلوگیری از حدس زدن رمز)
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
});

// فقط برای کاربران واردشده
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    
    // تغییر رمز عبور توسط خود کاربر
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/password', [PasswordController::class, 'update'])->name('password.update');
    Route::get('/dashboard', function () {
        return view('dashboard', [
            'productCount' => Product::where('is_active', true)->count(),
            'lowStockCount' => Product::where('is_active', true)->whereColumn('physical_stock', '<=', 'min_stock')->count(),
            'activeReservations' => StockReservation::where('status', 'active')->count(),
            'categoryCount' => Category::where('is_active', true)->count(),
        ]);
    })->name('dashboard');
    // مسیرهای آزمایشی برای تست دسترسی نقش‌ها (بعداً حذف می‌شوند)
    Route::get('/admin-test', fn () => 'بخش مدیر سیستم')
        ->middleware('role:system_admin');
    Route::get('/manager-test', fn () => 'بخش مدیریت انبار')
        ->middleware('role:system_admin,warehouse_manager');
});