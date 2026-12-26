<?php

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ProductThumbnail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * فهرست کالا و موجودی برای اپ (فقط خواندن).
 */
class ProductController extends Controller
{
    /**
     * GET /api/v1/app/products?search=&active=1&page=1
     */
    public function index(Request $request, ProductThumbnail $thumbnails): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'active' => ['nullable', 'boolean'],
        ]);

        $search = trim((string) $request->query('search', ''));

        $page = Product::with(['unit:id,name', 'category:id,name', 'images:id,product_id,path,sort_order'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")))
            ->when($request->has('active'), fn ($q) => $q->where('is_active', $request->boolean('active')))
            ->orderBy('sku')
            ->paginate(30);

        return response()->json([
            'success' => true,
            'data' => $page->getCollection()->map(fn (Product $p) => [
                'sku' => $p->sku,
                'name' => $p->name,
                'brand' => $p->brand,
                'image_url' => $thumbnails->urlFor($p),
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
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
