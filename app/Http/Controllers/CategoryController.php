<?php

namespace App\Http\Controllers;

use App\Http\Requests\CategoryRequest;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CategoryController extends Controller
{
    // صفحه فهرست همه دسته‌ها
    public function index(Request $request)
    {
        // پیش‌فرض: فقط دسته‌های فعال؛ با ?show_inactive=1 غیرفعال‌ها هم دیده می‌شوند
        $showInactive = $request->boolean('show_inactive');

        $categories = Category::query()
            ->when(! $showInactive, fn ($q) => $q->where('is_active', true))
            ->withCount([
                'products',
                // کالاهای فعالی که موجودی قابل فروششان به حداقل رسیده
                'products as low_stock_count' => fn ($q) => $q
                    ->where('is_active', true)
                    ->whereRaw('physical_stock - reserved_stock <= min_stock'),
            ])
            // سه کالای اول هر دسته، هر کدام با تصویر اصلی‌اش (برای عکس‌های کوچک کنار نام دسته)
            ->with(['products' => fn ($q) => $q
                ->select('id', 'category_id', 'name')
                ->orderBy('id')
                ->limit(3)
                ->with(['images' => fn ($i) => $i->limit(1)]),
            ])
            ->orderBy('name')
            ->get();

        return view('categories.index', compact('categories', 'showInactive'));
    }

    // صفحه فرم خالی برای دسته جدید
    public function create()
    {
        // یک دسته خالی (ذخیره‌نشده) که فرم با آن پر شود؛ پیش‌فرض: فعال
        $category = new Category(['is_active' => true]);

        // دسته جدید هنوز کالایی ندارد؛ پیش‌نمایش حالت خالی نشان داده می‌شود
        $preview = ['images' => collect(), 'active' => 0, 'available' => 0];

        return view('categories.create', compact('category', 'preview'));
    }

    // ذخیره دسته جدید و برگشت به فهرست
    public function store(CategoryRequest $request)
    {
        // دسته و رویداد همگام‌سازی‌اش در یک تراکنش ثبت می‌شوند (الگوی Outbox)
        $category = DB::transaction(fn () => Category::create([
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'is_active' => $request->boolean('is_active'),
        ]));

        return redirect()->route('categories.index')
            ->with('success', __('دسته «:name» اضافه شد.', ['name' => $category->name]))
            ->with('highlight', $category->id);
    }

    // صفحه فرم پرشده برای ویرایش
    public function edit(Category $category)
    {
        // تعداد کالاها برای نمایش پیام «این دسته N کالا دارد»
        $category->loadCount('products');

        $activeProducts = $category->products()->where('is_active', true);

        // داده‌های کارت پیش‌نمایش: تصویر اصلی تا پنج کالای فعال، و تعداد کالاهای فعال و موجود
        $preview = [
            'images' => (clone $activeProducts)
                ->with(['images' => fn ($i) => $i->limit(1)])
                ->orderBy('id')
                ->limit(5)
                ->get()
                ->map(fn ($product) => ['url' => $product->images->first()?->url, 'name' => $product->name])
                ->filter(fn ($image) => $image['url'])
                ->values(),
            'active' => (clone $activeProducts)->count(),
            'available' => (clone $activeProducts)->whereRaw('physical_stock - reserved_stock > 0')->count(),
        ];

        return view('categories.edit', compact('category', 'preview'));
    }

    // ذخیره تغییرات و برگشت به فهرست
    public function update(CategoryRequest $request, Category $category)
    {
        DB::transaction(fn () => $category->update([
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'is_active' => $request->boolean('is_active'),
        ]));

        return redirect()->route('categories.index')
            ->with('success', __('تغییرات دسته «:name» ذخیره شد.', ['name' => $category->name]))
            ->with('highlight', $category->id);
    }

    // فعال یا غیرفعال کردن دسته (از خود جدول فهرست)
    public function toggle(Request $request, Category $category)
    {
        DB::transaction(fn () => $category->update(['is_active' => ! $category->is_active]));

        $message = $category->is_active
            ? __('دسته «:name» دوباره فعال شد.', ['name' => $category->name])
            : __('دسته «:name» غیرفعال شد؛ :count کالای آن دیگر برای فروش نمایش داده نمی‌شوند.', ['name' => $category->name, 'count' => $category->products()->count()]);

        // اگر کاربر در حالت «نمایش غیرفعال‌ها» بود، همان حالت حفظ می‌شود
        return redirect()->route('categories.index', $request->boolean('show_inactive') ? ['show_inactive' => 1] : [])
            ->with('success', $message)
            ->with('highlight', $category->id);
    }
}