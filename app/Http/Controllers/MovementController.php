<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * صفحه «گردش موجودی»: دفتر همه تغییرات موجودی و رزرو.
 * فقط خواندنی است؛ ردیف‌های stock_movements هیچ‌وقت ویرایش یا حذف نمی‌شوند.
 */
class MovementController extends Controller
{
    // بازه‌های زمانی فیلتر: کلید ← [عنوان، تعداد روز قبل از امروز]
    private const PERIODS = [
        'today' => ['امروز', 0],
        '7' => ['۷ روز اخیر', 6],
        '30' => ['۳۰ روز اخیر', 29],
    ];

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $kind = array_key_exists($request->query('kind'), StockMovement::KINDS) ? $request->query('kind') : null;
        $source = in_array($request->query('source'), ['user', 'api'], true) ? $request->query('source') : null;
        $period = array_key_exists($request->query('period'), self::PERIODS) ? $request->query('period') : null;

        // ?product=SKU ← فقط گردش یک کالا (از صفحه موجودی یا جزئیات کالا)
        $sku = $request->query('product');
        $product = filled($sku) ? Product::where('sku', $sku)->first() : null;

        $movements = StockMovement::query()
            ->with(['product.images' => fn ($q) => $q->limit(1), 'transaction.type', 'reservation', 'user', 'apiClient'])
            ->when(filled($sku), fn (Builder $q) => $q->where('product_id', $product?->id ?? 0))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereHas('product', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                ->orWhereHas('transaction', fn ($t) => $t->where('document_number', 'like', "%{$search}%"))
                ->orWhereHas('reservation', fn ($r) => $r->where('external_order_id', 'like', "%{$search}%"))))
            ->when($kind, fn (Builder $q) => $q->ofKind($kind))
            // منبع: کاربران پنل (user_id دارد) یا سامانه‌های متصل و زمان‌بندی خودکار (user_id ندارد)
            ->when($source === 'user', fn (Builder $q) => $q->whereNotNull('user_id'))
            ->when($source === 'api', fn (Builder $q) => $q->whereNull('user_id'))
            ->when($period, fn (Builder $q) => $q->where('created_at', '>=', now()->startOfDay()->subDays(self::PERIODS[$period][1])))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $user = $request->user();
        $isManager = $user->role->name === 'warehouse_manager';

        // لینک شماره سند فقط وقتی که کاربر اجازه دیدن آن سند را دارد (اپراتور فقط اسناد خودش)
        $canOpenDocument = fn ($document) => $document && ($isManager || $document->created_by === $user->id);

        $kinds = array_map(fn ($k) => $k[0], StockMovement::KINDS);
        $periods = array_map(fn ($p) => $p[0], self::PERIODS);
        $filtered = $search !== '' || $kind || $source || $period || filled($sku);

        return view('movements.index', compact(
            'movements', 'search', 'kind', 'source', 'period', 'product', 'kinds', 'periods', 'filtered', 'canOpenDocument'
        ));
    }
}