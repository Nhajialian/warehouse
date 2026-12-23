<?php

namespace App\Services;

use App\Models\Category;
use App\Models\InventoryTransactionItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockReservation;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * محاسبه گزارش‌های انبار. همه گزارش‌ها از جدول‌های اصلی (کالاها، گردش موجودی، رزروها، اسناد) خوانده می‌شوند؛
 * هیچ عددی جداگانه ذخیره نمی‌شود، پس گزارش همیشه با دفتر گردش یکی است.
 */
class ReportService
{
    // پیش‌بینی: موجودی پیشنهادی برای چند روز آینده کافی باشد
    public const COVER_DAYS = 14;

    // اگر کالا زودتر از این تعداد روز تمام شود، «فوری» است (زمان تقریبی رسیدن کالای تازه)
    public const URGENT_DAYS = 3;

    // امروز و روزهای تقویمی پیش از آن؛ مبدأ پنل، بات و پیشنهاد سفارش یکسان است.
    public static function periodStart(int $days): CarbonInterface
    {
        return now()->startOfDay()->subDays($days - 1);
    }

    // خروج واقعی (فروش و مصرف) — اصلاح موجودی شمارش، خروج واقعی حساب نمی‌شود
    private function outflow(Builder $query): Builder
    {
        return $query->whereIn('movement_type', ['issue', 'finalize'])->where('on_hand_change', '<', 0);
    }

    private function inCategory(Builder $query, ?int $categoryId): Builder
    {
        return $query->when($categoryId, fn ($q) => $q->whereHas('product', fn ($p) => $p->where('category_id', $categoryId)));
    }

    // ---------- ۱. موجودی به تفکیک دسته (لحظه فعلی) ----------
    public function stock(?int $categoryId): Collection
    {
        return Category::query()
            ->when($categoryId, fn ($q) => $q->whereKey($categoryId))
            ->whereHas('products', fn ($q) => $q->where('is_active', true))
            ->withCount(['products as items' => fn ($q) => $q->where('is_active', true)])
            ->withSum(['products as physical' => fn ($q) => $q->where('is_active', true)], 'physical_stock')
            ->withSum(['products as reserved' => fn ($q) => $q->where('is_active', true)], 'reserved_stock')
            ->withCount(['products as low' => fn ($q) => $q->where('is_active', true)->whereRaw('physical_stock - reserved_stock <= min_stock')])
            ->orderBy('name')
            ->get()
            ->map(fn ($c) => (object) [
                'name' => $c->name,
                'items' => (int) $c->items,
                'physical' => (int) $c->physical,
                'reserved' => (int) $c->reserved,
                'available' => (int) $c->physical - (int) $c->reserved,
                'low' => (int) $c->low,
            ]);
    }

    // ---------- ۲. ورود و خروج روزانه ----------
    // برای هر روز بازه: جمع ورود و جمع خروج (همه انواع، شامل اصلاح موجودی)
    public function flow(CarbonInterface $from, int $days, ?int $categoryId): Collection
    {
        $rows = $this->inCategory(StockMovement::query(), $categoryId)
            ->where('created_at', '>=', $from)
            ->where('on_hand_change', '!=', 0)
            ->selectRaw('DATE(created_at) as day')
            ->selectRaw('SUM(CASE WHEN on_hand_change > 0 THEN on_hand_change ELSE 0 END) as qty_in')
            ->selectRaw('SUM(CASE WHEN on_hand_change < 0 THEN -on_hand_change ELSE 0 END) as qty_out')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        // روزهای بدون گردش هم با صفر در نمودار می‌آیند
        return collect(range(0, $days - 1))->map(function ($i) use ($from, $rows) {
            $date = $from->copy()->addDays($i);
            $row = $rows->get($date->toDateString());

            return (object) ['date' => $date, 'in' => (int) ($row->qty_in ?? 0), 'out' => (int) ($row->qty_out ?? 0)];
        });
    }

    // ---------- ۳. ورود و خروج به تفکیک نوع عملیات ----------
    public function byType(CarbonInterface $from, ?int $categoryId): Collection
    {
        $kind = "CASE WHEN stock_movements.movement_type IN ('issue', 'adjustment') THEN transaction_types.code ELSE stock_movements.movement_type END";

        return $this->inCategory(StockMovement::query(), $categoryId)
            ->leftJoin('inventory_transactions', 'inventory_transactions.id', '=', 'stock_movements.inventory_transaction_id')
            ->leftJoin('transaction_types', 'transaction_types.id', '=', 'inventory_transactions.transaction_type_id')
            ->where('stock_movements.created_at', '>=', $from)
            ->where('stock_movements.on_hand_change', '!=', 0)
            ->selectRaw("{$kind} as kind")
            ->selectRaw('SUM(ABS(stock_movements.on_hand_change)) as qty')
            ->selectRaw('SUM(CASE WHEN stock_movements.on_hand_change > 0 THEN 1 ELSE 0 END) as ins')
            ->groupByRaw($kind)
            ->orderByDesc('qty')
            ->get()
            ->map(fn ($r) => (object) [
                'kind' => $r->kind,
                'label' => __(StockMovement::KINDS[$r->kind][0] ?? $r->kind),
                'in' => $r->ins > 0,
                'qty' => (int) $r->qty,
            ]);
    }

    // ---------- ۴. رزروها ----------
    public function reservations(CarbonInterface $from): array
    {
        $byStatus = StockReservation::where('created_at', '>=', $from)
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $done = $byStatus->only(['finalized', 'released', 'expired'])->sum();

        return [
            'total' => $byStatus->sum(),
            'byStatus' => $byStatus,
            // نرخ تبدیل: از رزروهایی که تکلیفشان روشن شده، چند درصد به پرداخت رسیدند
            'successRate' => $done ? round(($byStatus['finalized'] ?? 0) / $done * 100) : null,
            'recent' => StockReservation::where('created_at', '>=', $from)
                ->withSum('items', 'quantity')->latest('id')->take(10)->get(),
        ];
    }

    // ---------- ۵. کمبود موجودی (لحظه فعلی) ----------
    public function low(?int $categoryId): Collection
    {
        return Product::where('is_active', true)
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->whereRaw('physical_stock - reserved_stock <= min_stock')
            ->with(['images' => fn ($q) => $q->limit(1), 'unit:id,name'])
            ->orderByRaw('physical_stock - reserved_stock')
            ->get();
    }

    // ---------- ۶. پرگردش و کم‌گردش ----------
    // مقدار خروج واقعی (فروش و مصرف) هر کالای فعال در بازه
    public function movers(CarbonInterface $from, ?int $categoryId): array
    {
        $out = $this->outflow(StockMovement::query())
            ->where('created_at', '>=', $from)
            ->selectRaw('product_id, SUM(-on_hand_change) as qty')
            ->groupBy('product_id')
            ->pluck('qty', 'product_id');

        $products = Product::where('is_active', true)
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->with(['images' => fn ($q) => $q->limit(1)])
            ->get()
            ->map(fn ($p) => tap($p, fn ($p) => $p->out_qty = (int) ($out[$p->id] ?? 0)));

        return [
            'top' => $products->where('out_qty', '>', 0)->sortByDesc('out_qty')->take(8)->values(),
            'bottom' => $products->sortBy([['out_qty', 'asc'], ['physical_stock', 'desc']])->take(8)->values(),
        ];
    }

    // ---------- ۷. مغایرت‌های شمارش ----------
    // اقلام اسناد «اصلاح موجودی» در بازه؛ کاهش = کسری، افزایش = اضافه
    public function discrepancies(CarbonInterface $from, ?int $categoryId): Collection
    {
        return InventoryTransactionItem::query()
            ->whereHas('transaction', fn ($q) => $q->where('created_at', '>=', $from)
                ->whereIn('status', ['approved', 'pending_approval'])
                ->whereHas('type', fn ($t) => $t->whereIn('code', ['adjustment_increase', 'adjustment_decrease'])))
            ->when($categoryId, fn ($q) => $q->whereHas('product', fn ($p) => $p->where('category_id', $categoryId)))
            ->with(['transaction.type', 'product.images' => fn ($q) => $q->limit(1)])
            ->latest('id')
            ->get()
            ->map(fn ($item) => tap($item, fn ($i) => $i->diff = $i->transaction->type->code === 'adjustment_decrease' ? -$i->quantity : $i->quantity));
    }

    // ---------- ۸. پیش‌بینی اتمام موجودی و پیشنهاد سفارش  ----------
    // میانگین خروج روزانه = خروج واقعی بازه ÷ تعداد روز
    // روز تا اتمام      = قابل فروش ÷ میانگین خروج روزانه
    // پیشنهاد سفارش     = (میانگین روزانه × COVER_DAYS) − قابل فروش، اگر مثبت باشد
    // همان محاسبه برای یک کالا (برای پیام‌های بات بله). daysLeft = null یعنی در این بازه خروجی نداشته
    public function productForecast(Product $p, int $days = 30): object
    {
        $out = (int) $this->outflow(StockMovement::query())
            ->where('product_id', $p->id)
            ->where('created_at', '>=', self::periodStart($days))
            ->sum('on_hand_change');

        $daily = -$out / $days;
        $available = max($p->available_stock, 0);

        return (object) [
            'daily' => $daily,
            'daysLeft' => $daily > 0 ? $available / $daily : null,
            // بدون سابقه فروش: حداقل تا دو برابر حداقل موجودی
            'suggest' => $daily > 0
                ? max((int) ceil($daily * self::COVER_DAYS) - $available, 0)
                : max($p->min_stock * 2 - $available, 0),
        ];
    }

    public function forecast(CarbonInterface $from, int $days, ?int $categoryId): Collection
    {
        $out = $this->outflow(StockMovement::query())
            ->where('created_at', '>=', $from)
            ->selectRaw('product_id, SUM(-on_hand_change) as qty')
            ->groupBy('product_id')
            ->pluck('qty', 'product_id');

        return Product::where('is_active', true)
            ->whereIn('id', $out->keys())
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->with(['images' => fn ($q) => $q->limit(1), 'unit:id,name'])
            ->get()
            ->map(function (Product $p) use ($out, $days) {
                $daily = $out[$p->id] / $days;
                $available = max($p->available_stock, 0);

                return (object) [
                    'product' => $p,
                    'daily' => $daily,
                    'daysLeft' => $available / $daily,
                    'suggest' => max((int) ceil($daily * self::COVER_DAYS) - $available, 0),
                ];
            })
            ->sortBy('daysLeft')
            ->values();
    }
}