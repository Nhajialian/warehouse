<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\StockOperationException;
use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class StockController extends Controller
{
    /**
     * POST /api/v1/stock/check
     * استعلام موجودی قابل فروش چند کالا. چیزی رزرو نمی‌شود.
     */
    public function check(Request $request)
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.sku' => ['required', 'string', 'max:64'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $skus = array_column($validated['items'], 'sku');

        if (count($skus) !== count(array_unique($skus, SORT_STRING))) {
            throw new StockOperationException('duplicate_product', 'هر کالا فقط یک‌بار در سفارش می‌آید.');
        }

        // فقط کالاهای فعالِ دسته‌های فعال (همان شرط رزرو)؛ بقیه یعنی موجودی صفر
        $products = Product::whereIn('sku', $skus)
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->get()
            ->keyBy('sku');

        $result = array_map(function ($item) use ($products) {
            $available = $products->get($item['sku'])?->available_stock ?? 0;

            return [
                'sku' => $item['sku'],
                'requested' => $item['quantity'],
                'available_stock' => $available,
                'is_available' => $item['quantity'] <= $available,
            ];
        }, $validated['items']);

        return response()->json(['success' => true, 'data' => $result]);
    }
}