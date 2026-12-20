<?php

namespace App\Http\Controllers;

use App\Exceptions\StockOperationException;
use App\Http\Requests\CountRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * شمارش موجودی (انبارگردانی) یک دسته.
 * کاربر عدد واقعی قفسه را وارد می‌کند؛ سامانه اختلاف با موجودی ثبت‌شده را حساب می‌کند و
 * برای کسری‌ها سند «اصلاح موجودی (کاهش)» و برای اضافه‌ها سند «اصلاح موجودی (افزایش)» می‌سازد.
 * موجودی مستقیم دست نمی‌خورد؛ همه چیز از راه StockService و سند انجام می‌شود تا در گردش ثبت شود.
 */
class CountController extends Controller
{
    public function __construct(private StockService $stock)
    {
    }

    public function create(Request $request)
    {
        // دسته‌هایی که کالای قابل شمارش دارند
        $categories = Category::whereHas('products', fn ($q) => $this->countable($q))
            ->withCount(['products' => fn ($q) => $this->countable($q)])
            ->orderBy('name')
            ->get();

        $category = $categories->firstWhere('id', (int) old('category_id', $request->query('category'))) ?? $categories->first();

        $products = $category
            ? $this->countable(Product::where('category_id', $category->id))
                ->with(['unit:id,name', 'images' => fn ($q) => $q->limit(1)])
                ->orderBy('name')
                ->get()
            : collect();

        $isManager = $request->user()->role->name === 'warehouse_manager';

        return view('counts.create', compact('categories', 'category', 'products', 'isManager'));
    }

    public function store(CountRequest $request)
    {
        $user = $request->user();
        $isManager = $user->role->name === 'warehouse_manager';
        $category = Category::findOrFail($request->validated('category_id'));

        // فقط کالاهای قابل شمارش همین دسته پذیرفته می‌شوند
        $products = $this->countable(Product::where('category_id', $category->id))
            ->whereIn('id', array_keys($request->validated('counts')))
            ->get()
            ->keyBy('id');

        // اختلاف هر کالا: عدد شمارش‌شده منهای موجودی کل ثبت‌شده
        $decrease = [];
        $increase = [];
        foreach ($request->validated('counts') as $id => $counted) {
            $product = $products->get($id);
            if (! $product) {
                return back()->withInput()->withErrors([
                    'counts' => __('دسته‌بندی یا وضعیت یک یا چند کالا در حین شمارش تغییر کرده است. لطفاً فهرست کالاها را دوباره بررسی و شمارش را تکرار کنید.'),
                ]);
            }
            $diff = (int) $counted - $product->physical_stock;
            if ($diff < 0) {
                $decrease[] = ['product_id' => $product->id, 'quantity' => -$diff];
            } elseif ($diff > 0) {
                $increase[] = ['product_id' => $product->id, 'quantity' => $diff];
            }
        }

        if ($decrease === [] && $increase === []) {
            return redirect()->route('counts.create', ['category' => $category->id])
                ->with('success', __('شمارش :n کالا با موجودی سامانه برابر بود؛ سند اصلاحی لازم نشد.', ['n' => count($request->validated('counts'))]));
        }

        $notes = trim(__('شمارش موجودی دسته «:name»', ['name' => $category->name]) . "\n" . $request->validated('notes'));

        try {
            // هر دو سند با هم ثبت می‌شوند یا هیچ‌کدام
            $documents = DB::transaction(fn () => collect([
                $decrease ? $this->stock->createDocument('adjustment_decrease', $decrease, $user, $notes, 'manual', approveNow: $isManager) : null,
                $increase ? $this->stock->createDocument('adjustment_increase', $increase, $user, $notes, 'manual', approveNow: $isManager) : null,
            ])->filter());
        } catch (StockOperationException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $numbers = $documents->pluck('document_number')->implode('، ');
        $message = $isManager
            ? __('مغایرت‌ها با سند :numbers اصلاح و روی موجودی اعمال شد.', ['numbers' => $numbers])
            : __('سند :numbers برای مغایرت‌ها ثبت شد و بعد از تأیید مدیر انبار روی موجودی اعمال می‌شود.', ['numbers' => $numbers]);

        return redirect()->route('documents.index', ['tab' => 'all'])
            ->with('success', $message)
            ->with('highlight', $documents->first()->id);
    }

    // قابل شمارش: کالای فعال، یا کالای غیرفعالی که هنوز موجودی دارد
    private function countable($query)
    {
        return $query->where(fn ($q) => $q->where('is_active', true)->orWhere('physical_stock', '>', 0));
    }
}
