<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ProductController extends Controller
{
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

        $query = Product::with(['category', 'unit'])->orderBy('id');

        if (! empty($validated['updated_since'])) {
            $query->where('updated_at', '>=', Carbon::parse($validated['updated_since'])->utc());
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
        $product = Product::with(['category', 'unit'])->where('sku', $sku)->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => new ProductResource($product),
        ]);
    }
}