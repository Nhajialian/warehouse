<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\ProductThumbnail;
use App\Services\StockAlertService;
use App\Services\SyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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

    // فرم کالای جدید
    public function create()
    {
        $product = new Product(['is_active' => true, 'discount_percent' => 0, 'min_stock' => 0]);

        return view('products.create', $this->formData($product));
    }

    // ذخیره کالای جدید
    public function store(ProductRequest $request)
    {
        $product = DB::transaction(function () use ($request) {
            // رویدادهای خودکار مدل‌ها خاموش می‌شوند تا برای هر تصویر و هر ویژگی جدا خبر ثبت نشود؛
            // در پایان فقط یک رویداد «کالای جدید» با اطلاعات کامل ثبت می‌شود
            $product = Model::withoutEvents(function () use ($request) {
                $product = Product::create($request->productData());
                $this->syncSpecifications($product, $request->specifications());
                $this->syncImages($product, $request);

                return $product;
            });

            app(SyncService::class)->record($product, SyncService::PRODUCT_CREATED);

            return $product;
        });

        return redirect()->route('products.index')
            ->with('success', __('کالای «:name» افزوده شد. موجودی اولیه را با سند ورود ثبت کنید.', ['name' => $product->name]))
            ->with('highlight', $product->id);
    }

    // فرم ویرایش کالا
    public function edit(Product $product)
    {
        $product->load(['images', 'specifications']);

        return view('products.edit', $this->formData($product));
    }

    // ذخیره تغییرات کالا
    public function update(ProductRequest $request, Product $product)
    {
        DB::transaction(function () use ($request, $product) {
            $changed = Model::withoutEvents(function () use ($request, $product) {
                $product->fill($request->productData());
                $infoChanged = $product->isDirty();

                // اگر مدیر دسته کالا را عوض کند یا خودش فعالش کند، علامت «غیرفعال به خاطر دسته» پاک می‌شود
                if ($product->isDirty('category_id') || $product->is_active) {
                    $product->deactivated_by_category = false;
                }
                $product->save();

                $specsChanged = $this->syncSpecifications($product, $request->specifications());
                $imagesChanged = $this->syncImages($product, $request);

                // اگر فقط تصویر یا مشخصات عوض شده، زمان تغییر کالا را به‌روز کن (برای updated_since)
                if (! $infoChanged && ($specsChanged || $imagesChanged)) {
                    $product->touch();
                }

                return $infoChanged || $specsChanged || $imagesChanged;
            });

            // فقط اگر واقعاً چیزی عوض شده، یک رویداد برای سامانه‌های متصل ثبت شود
            if ($changed) {
                app(SyncService::class)->record($product, SyncService::PRODUCT_UPDATED);
            }

            // نوآوری: اگر با عوض شدن حداقل موجودی کالا کم‌موجود شد، هشدار برای مدیر انبار
            // (ذخیره بالا بدون رویداد مدل است، پس بررسی هشدار را این‌جا خودمان صدا می‌زنیم)
            app(StockAlertService::class)->check($product);
        });

        return redirect()->route('products.index')
            ->with('success', __('تغییرات کالای «:name» ذخیره شد.', ['name' => $product->name]))
            ->with('highlight', $product->id);
    }

    // داده‌های مشترک فرم ایجاد و ویرایش
    private function formData(Product $product): array
    {
        // دسته‌های فعال، به‌اضافه دسته فعلی کالا حتی اگر غیرفعال شده باشد
        $categories = Category::where('is_active', true)
            ->when($product->category_id, fn ($q) => $q->orWhere('id', $product->category_id))
            ->orderBy('name')
            ->get(['id', 'name']);

        $units = Unit::orderBy('id')->get(['id', 'name']);

        return compact('product', 'categories', 'units');
    }

    // مشخصات فنی را با فهرست تازه یکی می‌کند. خروجی: آیا چیزی عوض شد؟
    private function syncSpecifications(Product $product, array $rows): bool
    {
        $current = $product->specifications()->orderBy('sort_order')->get(['name', 'value'])
            ->map(fn ($spec) => ['name' => $spec->name, 'value' => $spec->value])->all();

        if ($current === $rows) {
            return false;   // بدون تغییر
        }

        // ساده‌ترین راه مطمئن: همه را پاک کن و به ترتیب فرم دوباره بساز
        $product->specifications()->delete();
        foreach ($rows as $i => $row) {
            $product->specifications()->create($row + ['sort_order' => $i + 1]);
        }

        return true;
    }

    // حذف، افزودن و ترتیب تصاویر. خروجی: آیا چیزی عوض شد؟
    private function syncImages(Product $product, ProductRequest $request): bool
    {
        $changed = false;
        $disk = Storage::disk('public');

        // ۱) حذف تصاویر علامت‌خورده (فقط تصاویر همین کالا)
        $toRemove = $product->images()->whereIn('id', $request->validated('remove_images', []))->get();
        foreach ($toRemove as $image) {
            // فایل فقط بعد از ثبت موفق تراکنش پاک می‌شود؛ اگر ذخیره لغو شود، تصویر سالم می‌ماند
            if (! Str::startsWith($image->path, ['http://', 'https://'])) {
                $path = $image->path;
                DB::afterCommit(fn () => $disk->delete([$path, ProductThumbnail::path($path)]));
            }
            $image->delete();
            $changed = true;
        }

        // ۲) ذخیره تصاویر تازه در storage/app/public/products
        $order = (int) $product->images()->max('sort_order');
        foreach ($request->file('images', []) as $file) {
            $path = $file->store('products', 'public');
            $product->images()->create([
                'path' => $path,
                'sort_order' => ++$order,
            ]);
            DB::afterCommit(fn () => app(ProductThumbnail::class)->generate($path));
            $changed = true;
        }

        // ۳) تصویر اصلی اول قرار می‌گیرد و بقیه به ترتیب قبلی پشت سرش
        $images = $product->images()->orderBy('sort_order')->orderBy('id')->get();
        $ordered = $images;
        $mainId = (int) $request->validated('main_image');
        if ($mainId && $images->contains('id', $mainId)) {
            $ordered = $images->sortBy(fn ($image) => $image->id === $mainId ? 0 : 1)->values();
        }
        $orderChanged = $ordered->pluck('id')->all() !== $images->pluck('id')->all();

        // شماره‌گذاری دوباره ۱، ۲، ۳… فقط وقتی ترتیب یا تعداد تصاویر عوض شده باشد
        if ($changed || $orderChanged) {
            foreach ($ordered as $i => $image) {
                if ($image->sort_order !== $i + 1) {
                    $image->update(['sort_order' => $i + 1]);
                }
            }
        }

        return $changed || $orderChanged;
    }

    // شرط هر زبانه. «قابل فروش» = فیزیکی − رزروشده
    private function applyTab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'low' => $query->where('is_active', true)->lowStockOnly(),
            'out' => $query->where('is_active', true)
                ->whereRaw('physical_stock - reserved_stock <= 0'),
            'inactive' => $query->where('is_active', false),
            // «همه» فقط کالاهای فعال را نشان می‌دهد؛ غیرفعال‌ها در زبانه «غیرفعال» هستند
            default => $query->where('is_active', true),
        };
    }
}
