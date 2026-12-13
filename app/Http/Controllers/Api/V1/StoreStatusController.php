<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * فروشگاه اعلام می‌کند کالا یا دسته را در سایت خودش فعال یا غیرفعال کرده است.
 *
 * این وضعیت فقط برای اطلاع مدیر انبار ذخیره می‌شود و جدا از is_active (فعال بودن در انبار) است:
 * موجودی، رزرو، ثبت ورود و فروش کانال‌های دیگر را تغییر نمی‌دهد.
 * به‌روزرسانی مستقیم با کوئری انجام می‌شود (نه با save) تا
 *   ۱) رویداد همگام‌سازی نسازد (وگرنه همان تغییر دوباره به فروشگاه برمی‌گشت)،
 *   ۲) updated_at کالا عوض نشود و در updated_since دوباره دیده نشود.
 */
class StoreStatusController extends Controller
{
    // PATCH /api/v1/products/{sku}/store-status   بدنه: {"is_active": false}
    public function product(Request $request, string $sku): JsonResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        $product = Product::where('sku', $sku)->firstOrFail();
        $this->save(Product::class, $product->id, (bool) $data['is_active']);

        return response()->json([
            'success' => true,
            'data' => ['sku' => $product->sku, 'store_is_active' => (bool) $data['is_active']],
        ]);
    }

    // PATCH /api/v1/categories/{id}/store-status   بدنه: {"is_active": false}
    public function category(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        $category = Category::findOrFail($id);
        $this->save(Category::class, $category->id, (bool) $data['is_active']);

        return response()->json([
            'success' => true,
            'data' => ['id' => $category->id, 'store_is_active' => (bool) $data['is_active']],
        ]);
    }

    private function save(string $model, int $id, bool $active): void
    {
        $model::whereKey($id)->toBase()->update([
            'store_is_active' => $active,
            'store_status_changed_at' => now(),
        ]);
    }
}
