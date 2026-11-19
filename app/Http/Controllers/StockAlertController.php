<?php

namespace App\Http\Controllers;

use App\Models\StockAlert;
use App\Services\BaleService;
use Illuminate\Http\Request;

/**
 * صفحه «هشدارها و بات بله» — فقط مدیر انبار.
 * هشدارهای تأمین موجودی + وصل کردن حساب مدیر انبار به بات بله با کد یک‌بارمصرف.
 */
class StockAlertController extends Controller
{
    public const LINK_CODE_MINUTES = 10;

    public function index(Request $request, BaleService $bale)
    {
        $open = StockAlert::open()->with(['product.unit', 'product.images' => fn ($q) => $q->limit(1)])
            ->orderByRaw("type = 'lost_demand' desc")   // تقاضای ازدست‌رفته اول
            ->latest('last_seen_at')
            ->get();

        $resolved = StockAlert::where('status', 'resolved')->with('product')
            ->latest('resolved_at')->limit(10)->get();

        $stats = [
            'open' => $open->count(),
            'lost' => $open->where('type', StockAlert::LOST_DEMAND)->sum('lost_quantity'),
            'resolved30' => StockAlert::where('status', 'resolved')->where('resolved_at', '>=', now()->subDays(30))->count(),
        ];

        return view('alerts.index', [
            'open' => $open,
            'resolved' => $resolved,
            'stats' => $stats,
            'user' => $request->user(),
            'baleEnabled' => $bale->enabled(),
            'botUsername' => config('services.bale.username'),
        ]);
    }

    // کد ۶ رقمی یک‌بارمصرف؛ فقط هش آن ذخیره می‌شود و فقط همین یک بار نمایش داده می‌شود
    public function createLinkCode(Request $request)
    {
        $code = (string) random_int(100000, 999999);

        $request->user()->forceFill([
            'bale_link_code' => hash('sha256', $code),
            'bale_link_expires_at' => now()->addMinutes(self::LINK_CODE_MINUTES),
        ])->save();

        return redirect()->route('alerts.index')->with('bale_code', $code);
    }

    public function unlink(Request $request)
    {
        $request->user()->forceFill(['bale_chat_id' => null, 'bale_link_code' => null, 'bale_link_expires_at' => null])->save();

        return redirect()->route('alerts.index')->with('success', __('اتصال بله قطع شد؛ دیگر هشداری به بله فرستاده نمی‌شود.'));
    }
}
