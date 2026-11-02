<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ProductController extends Controller
{
    // رابطه‌هایی که در خروجی لازم‌اند؛ یک‌جا بارگذاری می‌شوند تا برای هر کالا کوئری جدا زده نشود
    private const RELATIONS = ['category', 'unit', 'images', 'specifications'];

    /**
     * GET /api/v1/products
     * بدون updated_since: فقط کالاهای فعال (همگام‌سازی اولیه).
     * با updated_since: همه کالاهای تغییرکرده از آن زمان، حتی غیرفعال‌شده‌ها
     * (تا فروشگاه بفهمد کالایی غیرفعال شده است).
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'updated_since' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Product::with(self::RELATIONS)->orderBy('id');

        if (! empty($validated['updated_since'])) {
            // زمان فروشگاه (معمولاً UTC با Z) به منطقه زمانی سامانه (تهران) تبدیل می‌شود،
            // چون updated_at در دیتابیس با همان منطقه زمانی سامانه ذخیره شده است
            $since = Carbon::parse($validated['updated_since'])->setTimezone(config('app.timezone'));
            $query->where('updated_at', '>=', $since);
        } else {
            $query->where('is_active', true);
        }

        $products = $query->paginate($validated['per_page'] ?? 50);

        return response()->json([
            'success' => true,
            'data' => ProductResource::collection($products->items()),
            'meta' => [
                'page' => $products->currentPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
                'last_page' => $products->lastPage(),
            ],
        ]);
    }

    /**
     * GET /api/v1/products/{sku}
     */
    public function show(string $sku)
    {
        $product = Product::with(self::RELATIONS)->where('sku', $sku)->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => new ProductResource($product),
        ]);
    }
}