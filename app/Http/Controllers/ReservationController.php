<?php

namespace App\Http\Controllers;

use App\Models\StockMovement;
use App\Models\StockReservation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * صفحه «رزروها»: فقط برای نظارت مدیر انبار.
 * رزرو را فقط سامانه متصل (از طریق API) می‌سازد، نهایی یا آزاد می‌کند؛
 * رزروی که تا مهلتش پرداخت نشود، دستور زمان‌بندی‌شده reservations:expire آزادش می‌کند.
 * به همین دلیل اینجا هیچ دکمه تغییری نیست.
 */
class ReservationController extends Controller
{
    // وضعیت‌ها: کلید ← [عنوان، رنگ برچسب، آیکون]
    public const STATUSES = [
        'active' => ['فعال', 'badge-info-soft', 'bi-hourglass-split'],
        'finalized' => ['نهایی‌شده', 'badge-success-soft', 'bi-check-circle'],
        'released' => ['آزادشده', 'badge-muted-soft', 'bi-arrow-repeat'],
        'expired' => ['منقضی‌شده', 'badge-muted-soft', 'bi-clock-history'],
    ];

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $tab = array_key_exists($request->query('tab'), self::STATUSES) || $request->query('tab') === 'all'
            ? $request->query('tab')
            : 'active';

        $base = StockReservation::query()
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('external_order_id', 'like', "%{$search}%")
                // جستجو با شماره رزرو، مثل 12 یا #12
                ->when(ctype_digit(ltrim($search, '#')), fn ($q) => $q->orWhere('id', (int) ltrim($search, '#')))));

        // تعداد هر وضعیت: یک بار برای کارت‌های آمار (کل) و یک بار برای زبانه‌ها (با جستجو)
        $countByStatus = fn (Builder $q) => $q->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all();
        $totals = $countByStatus(StockReservation::query());
        $counts = $countByStatus(clone $base);
        $counts['all'] = array_sum($counts);

        // تعداد کالایی که الان برای رزروهای فعال نگه داشته شده
        $heldUnits = (int) StockReservation::where('status', 'active')
            ->join('stock_reservation_items', 'stock_reservation_items.stock_reservation_id', '=', 'stock_reservations.id')
            ->sum('stock_reservation_items.quantity');

        $reservations = (clone $base)
            ->when($tab !== 'all', fn ($q) => $q->where('status', $tab))
            ->with(['apiClient:id,name', 'items.product.images' => fn ($q) => $q->limit(1)])
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $statuses = self::STATUSES;

        return view('reservations.index', compact('reservations', 'totals', 'counts', 'heldUnits', 'statuses', 'tab', 'search'));
    }

    public function show(StockReservation $reservation)
    {
        $reservation->load(['apiClient:id,name', 'items.product.images', 'items.product.unit', 'issueDocument']);

        // تاریخچه همین رزرو در دفتر گردش (رزرو، نهایی‌سازی یا آزادسازی)
        $movements = StockMovement::where('stock_reservation_id', $reservation->id)
            ->with(['product:id,name,sku', 'transaction.type', 'reservation'])
            ->orderBy('id')
            ->get();

        $status = self::STATUSES[$reservation->status];

        return view('reservations.show', compact('reservation', 'movements', 'status'));
    }
}