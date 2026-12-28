<?php

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\AppProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\ProductThumbnail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    private const RELATIONS = ['unit:id,name', 'category:id,name', 'images:id,product_id,path,sort_order'];

    public function __construct(private ProductThumbnail $thumbnails) {}

    /** GET /api/v1/app/products?search=&active=1&page=1 */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'active' => ['nullable', 'boolean'],
        ]);

        $manager = $request->user()->role->name === 'warehouse_manager';
        $search = trim((string) $request->query('search', ''));

        $page = Product::with(self::RELATIONS)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")))
            ->when($request->has('active'), fn ($q) => $q->where('is_active', $request->boolean('active')))
            ->orderBy('sku')
            ->paginate(30);

        return response()->json([
            'success' => true,
            'data' => $page->getCollection()->map(fn (Product $p) => $this->data($p, $manager))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function store(AppProductRequest $request): JsonResponse
    {
        return $this->save($request->validated() + ['is_active' => true, 'discount_percent' => 0]);
    }

    public function update(AppProductRequest $request, string $sku): JsonResponse
    {
        return $this->save($request->validated(), $sku);
    }

    private function save(array $input, ?string $sku = null): JsonResponse
    {
        try {
            $product = DB::transaction(function () use ($input, $sku) {
                $product = $sku === null ? new Product : Product::where('sku', $sku)->lockForUpdate()->firstOrFail();
                $product->fill($input);

                // کنترل با وضعیت نهایی داخل تراکنش، حتی وقتی PATCH فقط is_active دارد.
                $category = Category::sharedLock()->findOrFail($product->category_id);
                if ($product->is_active && ! $category->is_active) {
                    throw ValidationException::withMessages(['is_active' => 'دسته این کالا غیرفعال است؛ اول دسته را فعال کنید.']);
                }
                if ($product->isDirty('unit_id') && ! Unit::sharedLock()->findOrFail($product->unit_id)->is_active) {
                    throw ValidationException::withMessages(['unit_id' => 'واحد انتخاب‌شده غیرفعال است.']);
                }

                if ($product->exists && ($product->isDirty('category_id') || $product->is_active)) {
                    $product->deactivated_by_category = false;
                }

                // رویداد مدل همان مسیر همگام‌سازی و بررسی هشدار را اجرا می‌کند.
                if ($product->isDirty()) {
                    $product->save();
                }

                // مقادیر پیش‌فرض موجودی از پایگاه داده خوانده می‌شوند.
                return $product->refresh()->load(self::RELATIONS);
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            if ($sku !== null || ! Product::where('sku', $input['sku'])->exists()) {
                throw $e;
            }
            throw ValidationException::withMessages(['sku' => 'کالایی با این کد وجود دارد.']);
        }

        return response()->json(['success' => true, 'data' => $this->data($product, true)], $sku === null ? 201 : 200);
    }

    private function data(Product $p, bool $manager): array
    {
        return [
            'sku' => $p->sku,
            'name' => $p->name,
            'brand' => $p->brand,
            'image_url' => $this->thumbnails->urlFor($p),
            'category' => $p->category->name,
            'unit' => $p->unit->name,
            'physical_stock' => $p->physical_stock,
            'reserved_stock' => $p->reserved_stock,
            'available_stock' => $p->available_stock,
            'min_stock' => $p->min_stock,
            'price' => (int) $p->price,
            'discount_percent' => (int) $p->discount_percent,
            'final_price' => $p->final_price,
            'is_active' => (bool) $p->is_active,
        ] + ($manager ? [
            'category_id' => (int) $p->category_id,
            'unit_id' => (int) $p->unit_id,
            'short_description' => $p->short_description,
            'description' => $p->description,
        ] : []);
    }
}
