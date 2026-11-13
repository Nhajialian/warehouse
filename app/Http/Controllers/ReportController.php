<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\ReportService;
use Illuminate\Http\Request;

/**
 * گزارش‌های انبار (فقط مدیر انبار).
 * هر گزارش با ?type= انتخاب می‌شود؛ بازه زمانی (?days=) و دسته (?category=) برای همه مشترک است.
 */
class ReportController extends Controller
{
    // کلید ← [عنوان، آیا بازه زمانی دارد]
    public const TYPES = [
        'forecast' => ['پیش‌بینی اتمام موجودی', true],
        'flow' => ['گردش کالا', true],
        'bytype' => ['ورود و خروج به تفکیک نوع', true],
        'movers' => ['پرگردش و کم‌گردش', true],
        'low' => ['کمبود موجودی', false],
        'stock' => ['موجودی به تفکیک دسته', false],
        'discrepancies' => ['مغایرت‌ها', true],
        'reservations' => ['رزروها', true],
    ];

    public const RANGES = [7, 14, 30];

    public function __construct(private ReportService $reports)
    {
    }

    public function index(Request $request)
    {
        $type = array_key_exists($request->query('type'), self::TYPES) ? $request->query('type') : 'forecast';
        $days = in_array($request->integer('days'), self::RANGES, true) ? $request->integer('days') : 30;
        $categoryId = $request->integer('category') ?: null;

        // بازه: از ابتدای روز (days - 1) روز پیش تا اکنون؛ مثلاً ۷ روز = امروز و ۶ روز قبل
        $from = now()->startOfDay()->subDays($days - 1);

        $data = match ($type) {
            'forecast' => $this->reports->forecast($from, $days, $categoryId),
            'flow' => $this->reports->flow($from, $days, $categoryId),
            'bytype' => $this->reports->byType($from, $categoryId),
            'movers' => $this->reports->movers($from, $categoryId),
            'low' => $this->reports->low($categoryId),
            'stock' => $this->reports->stock($categoryId),
            'discrepancies' => $this->reports->discrepancies($from, $categoryId),
            'reservations' => $this->reports->reservations($from),
        };

        $categories = Category::orderBy('name')->get(['id', 'name']);
        $types = self::TYPES;
        $ranges = self::RANGES;

        return view('reports.index', compact('type', 'days', 'categoryId', 'from', 'data', 'categories', 'types', 'ranges'));
    }
}