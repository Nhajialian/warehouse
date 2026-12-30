<?php

namespace App\Http\Controllers;

use App\Exceptions\StockOperationException;
use App\Http\Requests\CountRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\TransactionType;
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

        $automatic = TransactionType::whereIn('code', ['adjustment_decrease', 'adjustment_increase'])
            ->where('is_active', true)->where('requires_approval', false)->pluck('code');
        $autoDecrease = $isManager || $automatic->contains('adjustment_decrease');
        $autoIncrease = $isManager || $automatic->contains('adjustment_increase');

        return view('counts.create', compact('categories', 'category', 'products', 'autoDecrease', 'autoIncrease'));
    }

    public function store(CountRequest $request)
    {
        $user = $request->user();
        $isManager = $user->role->name === 'warehouse_manager';
        $category = Category::findOrFail($request->validated('category_id'));

        try {
            return DB::transaction(fn () => $this->recordCount($request, $category, $isManager), 3);
        } catch (StockOperationException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    private function recordCount(CountRequest $request, Category $category, bool $isManager)
    {
        $counts = $request->validated('counts');
        $initial = json_decode((string) $request->validated('initial_stock'), true);
        $products = $this->countable(Product::where('category_id', $category->id))
            ->whereIn('id', array_keys($counts))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        // عدد اولیه فقط برای تشخیص فرم قدیمی است. مبنای محاسبه همیشه موجودی قفل‌شده است.
        foreach ($counts as $id => $counted) {
            $product = $products->get($id);
            if (! $product || ! is_array($initial) || ($initial[$id] ?? null) !== $product->physical_stock) {
                return back()->withInput($request->only('category_id'))->withErrors([
                    'counts' => __('موجودی، دسته‌بندی یا وضعیت کالا تغییر کرده یا فرم قدیمی است. هیچ اصلاحی ثبت نشد. لطفاً دوباره شمارش کنید.'),
                ]);
            }
        }

        if ($errors = $request->stockErrors($products)) {
            return back()->withInput()->withErrors($errors);
        }

        $decrease = [];
        $increase = [];
        foreach ($counts as $id => $counted) {
            $product = $products->get($id);
            $diff = (int) $counted - $product->physical_stock;
            if ($diff < 0) {
                $decrease[] = ['product_id' => $product->id, 'quantity' => -$diff];
            } elseif ($diff > 0) {
                $increase[] = ['product_id' => $product->id, 'quantity' => $diff];
            }
        }

        if ($decrease === [] && $increase === []) {
            return redirect()->route('counts.create', ['category' => $category->id])
                ->with('success', __('شمارش :n کالا با موجودی سامانه برابر بود؛ سند اصلاحی لازم نشد.', ['n' => count($counts)]));
        }

        $notes = trim(__('شمارش موجودی دسته «:name»', ['name' => $category->name]) . "\n" . $request->validated('notes'));

        // هر دو سند در همان تراکنش و پیش از آزاد شدن قفل‌ها ثبت می‌شوند.
        $user = $request->user();
        $documents = collect([
            $decrease ? $this->stock->createDocument('adjustment_decrease', $decrease, $user, $notes, 'manual', approveNow: $isManager) : null,
            $increase ? $this->stock->createDocument('adjustment_increase', $increase, $user, $notes, 'manual', approveNow: $isManager) : null,
        ])->filter();

        $message = $documents->map(function ($document) {
            $params = ['type' => $document->type->name, 'number' => $document->document_number];

            return $document->status === 'approved'
                ? __('سند :type با شماره :number تأیید و روی موجودی اعمال شد.', $params)
                : __('سند :type با شماره :number در انتظار تأیید مدیر انبار است.', $params);
        })->implode(' ');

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
