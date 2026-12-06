<?php

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * دفتر گردش موجودی برای اپ (فقط خواندن؛ همان صفحه «گردش موجودی» پنل).
 */
class MovementController extends Controller
{
    /** GET /api/v1/app/movements?product=SKU&kind=receipt&from=2026-12-01&to=2026-12-05&page=1 */
    public function index(Request $request)
    {
        $request->validate([
            'product' => ['nullable', 'string', 'max:50'],
            'kind' => ['nullable', Rule::in(array_keys(StockMovement::KINDS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $product = $request->query('product') ? Product::where('sku', $request->query('product'))->first() : null;

        $query = StockMovement::query()
            ->with(['product:id,sku,name', 'transaction.type', 'reservation', 'user:id,name'])
            ->when($request->query('product'), fn ($q) => $q->where('product_id', $product?->id ?? 0))
            ->when($request->query('kind'), fn ($q, $k) => $q->ofKind($k))
            ->when($request->query('from'), fn ($q, $d) => $q->where('created_at', '>=', $d.' 00:00:00'))
            ->when($request->query('to'), fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->latest('id');

        $page = $query->paginate(30);

        return response()->json([
            'success' => true,
            'data' => $page->getCollection()->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'created_at' => $m->created_at?->toIso8601String(),
                'product' => ['sku' => $m->product->sku, 'name' => $m->product->name],
                'kind' => $m->kind(),
                'kind_title' => StockMovement::KINDS[$m->kind()][0] ?? $m->kind(),
                'physical_change' => $m->on_hand_change,
                'reserved_change' => $m->reserved_change,
                'physical_after' => $m->on_hand_after,
                'reserved_after' => $m->reserved_after,
                'document_number' => $m->transaction?->document_number,
                'by' => $m->user?->name ?? 'سیستم / فروشگاه',
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
