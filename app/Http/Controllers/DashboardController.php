<?php

namespace App\Http\Controllers;

use App\Models\ApiLog;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\StockReservationItem;
use App\Models\SyncEvent;
use App\Models\User;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();

        // هر نقش داشبورد مخصوص خودش را می‌بیند
        if ($user->role->name === 'system_admin') {
            return view('dashboard', ['mode' => 'admin'] + $this->adminData());
        }

        return view('dashboard', ['mode' => 'warehouse'] + $this->warehouseData($user));
    }

    // داشبورد مدیر انبار و اپراتور انبار
    private function warehouseData(User $user): array
    {
        // کم‌موجودی یعنی «قابل فروش» به حداقل موجودی رسیده باشد (نه موجودی فیزیکی)؛
        // چون کالای رزروشده عملاً برای فروش جدید در دسترس نیست.
        $lowStock = Product::where('is_active', true)
            ->whereRaw('physical_stock - reserved_stock <= min_stock')
            ->with('unit');

        $isManager = $user->role->name === 'warehouse_manager';

        // مدیر همه اسناد منتظر تأیید را می‌بیند؛ اپراتور فقط اسناد خودش را
        $pending = InventoryTransaction::where('status', 'pending_approval')
            ->when(! $isManager, fn ($q) => $q->where('created_by', $user->id));

        $activeReservations = StockReservation::where('status', 'active');

        return [
            'isManager' => $isManager,
            'stats' => [
                'activeProducts' => Product::where('is_active', true)->count(),
                'allProducts' => Product::count(),
                'lowStock' => (clone $lowStock)->count(),
                // سهم وضعیت موجودی کالاهای فعال (برای نمودار حلقه‌ای؛ با زبانه‌های صفحه کالاها یکی است)
                'outStock' => Product::where('is_active', true)->whereRaw('physical_stock - reserved_stock <= 0')->count(),
                'lowOnlyStock' => Product::where('is_active', true)
                    ->whereRaw('physical_stock - reserved_stock > 0')
                    ->whereRaw('physical_stock - reserved_stock <= min_stock')->count(),
                'activeReservations' => (clone $activeReservations)->count(),
                'reservedQuantity' => (int) StockReservationItem::whereIn('stock_reservation_id', (clone $activeReservations)->select('id'))->sum('quantity'),
                'pendingDocuments' => (clone $pending)->count(),
            ],
            'lowStockProducts' => $lowStock->orderByRaw('physical_stock - reserved_stock')->limit(5)->get(),
            'pendingDocuments' => $pending->with(['type', 'creator'])->withCount('items')->latest()->limit(5)->get(),
            'movements' => StockMovement::with(['product', 'user', 'apiClient'])->latest('id')->limit(7)->get(),
        ];
    }

    // داشبورد مدیر سیستم: کاربران و سلامت ارتباط با فروشگاه
    private function adminData(): array
    {
        $today = ApiLog::where('created_at', '>=', now()->startOfDay());

        return [
            'stats' => [
                'activeUsers' => User::where('is_active', true)->count(),
                'apiToday' => (clone $today)->count(),
                'avgDuration' => (int) round((clone $today)->avg('duration_ms') ?? 0),
                'pendingEvents' => SyncEvent::where('status', 'pending')->count(),
                'failedEvents' => SyncEvent::where('status', 'failed')->count(),
            ],
            'lastFailure' => SyncEvent::where('status', 'failed')->latest('updated_at')->first(),
            'apiLogs' => ApiLog::with('apiClient')->latest('id')->limit(7)->get(),
            'users' => User::with('role')->orderByDesc('is_active')->orderBy('id')->limit(6)->get(),
        ];
    }
}