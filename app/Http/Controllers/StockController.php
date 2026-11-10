<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * صفحه «موجودی انبار»: وضعیت لحظه‌ای مقدار کالاها.
 * تفاوت با صفحه کالاها: آنجا اطلاعات کالا (قیمت، تصویر، مشخصات) است؛
 * اینجا فقط مقدارها، مرتب از نزدیک‌ترین کالا به اتمام، برای تصمیم «چه چیزی باید وارد شود».
 * فقط کالاهای فعال نمایش داده می‌شوند.
 */
class StockController extends Controller
{
    private const TABS = [
        'all' => 'همه',
        'low' => 'کم‌موجودی',
        'out' => 'ناموجود',
    ];

    // قابل فروش = فیزیکی − رزروشده (همان فرمول مدل Product)
    private const AVAILABLE = 'physical_stock - reserved_stock';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $categoryId = $request->integer('category') ?: null;
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'all';

        $active = Product::where('is_active', true);

        // کارت‌های آمار بالای صفحه (روی همه کالاهای فعال، بدون فیلتر)
        $stats = [
            'products' => (clone $active)->count(),
            'physical' => (int) (clone $active)->sum('physical_stock'),
            'reserved' => (int) (clone $active)->sum('reserved_stock'),
            'needsReceipt' => (clone $active)->whereRaw(self::AVAILABLE . ' <= min_stock')->count(),
        ];

        $base = (clone $active)
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('brand', 'like', "%{$search}%")))
            ->when($categoryId, fn (Builder $q) => $q->where('category_id', $categoryId));

        $counts = [];
        foreach (array_keys(self::TABS) as $key) {
            $counts[$key] = $this->applyTab(clone $base, $key)->count();
        }

        // مرتب‌سازی: نسبت «قابل فروش به حداقل موجودی» از کم به زیاد؛ یعنی فوری‌ترین کالا اول.
        // اگر حداقل صفر باشد، ۱ در نظر گرفته می‌شود تا تقسیم بر صفر نشود.
        $products = $this->applyTab(clone $base, $tab)
            ->with(['category:id,name', 'unit:id,name', 'images' => fn ($q) => $q->limit(1)])
            ->orderByRaw('(' . self::AVAILABLE . ') * 1.0 / (CASE WHEN min_stock < 1 THEN 1 ELSE min_stock END)')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $categories = Category::orderBy('name')->get(['id', 'name']);
        $tabs = self::TABS;

        return view('stock.index', compact('products', 'stats', 'counts', 'tabs', 'tab', 'search', 'categoryId', 'categories'));
    }

    private function applyTab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'low' => $query->whereRaw(self::AVAILABLE . ' > 0')->whereRaw(self::AVAILABLE . ' <= min_stock'),
            'out' => $query->whereRaw(self::AVAILABLE . ' <= 0'),
            default => $query,
        };
    }
}