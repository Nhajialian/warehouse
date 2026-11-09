<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    // زبانه‌های بالای فهرست: کلید در آدرس ← عنوان
    private const TABS = [
        'all' => 'همه',
        'low' => 'کم‌موجودی',
        'out' => 'ناموجود',
        'inactive' => 'غیرفعال',
    ];

    // فهرست کالاها با جستجو، فیلتر دسته، زبانه وضعیت و صفحه‌بندی
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $categoryId = $request->integer('category') ?: null;
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'all';

        // کوئری پایه: جستجو و دسته (زبانه‌ها روی همین اعمال می‌شوند)
        $base = Product::query()
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('brand', 'like', "%{$search}%")))
            ->when($categoryId, fn (Builder $q) => $q->where('category_id', $categoryId));

        // تعداد کالاهای هر زبانه (عددهای کنار عنوان زبانه)
        $counts = [];
        foreach (array_keys(self::TABS) as $key) {
            $counts[$key] = $this->applyTab(clone $base, $key)->count();
        }

        $products = $this->applyTab(clone $base, $tab)
            ->with([
                'category:id,name',
                'unit:id,name',
                'images' => fn ($q) => $q->limit(1),   // فقط تصویر اصلی برای فهرست
            ])
            ->orderBy('sku')
            ->paginate(12)
            ->withQueryString();   // جستجو و فیلتر در لینک صفحه‌های بعد حفظ شوند

        $categories = Category::orderBy('name')->get(['id', 'name']);
        $tabs = self::TABS;

        return view('products.index', compact('products', 'categories', 'counts', 'tabs', 'tab', 'search', 'categoryId'));
    }

    // صفحه جزئیات یک کالا (برای مدیر انبار و اپراتور؛ فقط خواندنی)
    public function show(Product $product)
    {
        $product->load(['category', 'unit', 'images', 'specifications']);

        // آخرین گردش‌های موجودی این کالا
        $movements = $product->movements()->latest('id')->limit(8)->get();

        return view('products.show', compact('product', 'movements'));
    }

    // شرط هر زبانه. «قابل فروش» = فیزیکی − رزروشده
    private function applyTab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'low' => $query->where('is_active', true)
                ->whereRaw('physical_stock - reserved_stock > 0')
                ->whereRaw('physical_stock - reserved_stock <= min_stock'),
            'out' => $query->where('is_active', true)
                ->whereRaw('physical_stock - reserved_stock <= 0'),
            'inactive' => $query->where('is_active', false),
            default => $query,
        };
    }
}