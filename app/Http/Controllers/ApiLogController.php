<?php

namespace App\Http\Controllers;

use App\Models\ApiClient;
use App\Models\ApiLog;
use Illuminate\Http\Request;

/**
 * لاگ API — فقط خواندنی، فقط مدیر سیستم.
 * ورودی: درخواست سامانه‌های متصل به انبار. خروجی: وب‌هوک‌هایی که انبار برای آن‌ها فرستاده.
 * محتوای درخواست و توکن‌ها هرگز ذخیره نمی‌شوند؛ فقط مسیر، کد پاسخ، زمان و کد خطا.
 */
class ApiLogController extends Controller
{
    public const PERIODS = ['today' => 'امروز', '7' => '۷ روز اخیر', '30' => '۳۰ روز اخیر', 'all' => 'همه'];

    public function index(Request $request)
    {
        $clientId = $request->integer('client') ?: null;
        $direction = in_array($request->query('direction'), ['inbound', 'outbound'], true) ? $request->query('direction') : null;
        $result = in_array($request->query('result'), ['ok', 'error'], true) ? $request->query('result') : null;
        $period = array_key_exists((string) $request->query('period'), self::PERIODS) ? (string) $request->query('period') : 'all';
        $search = trim((string) $request->query('search'));

        $isError = fn ($q) => $q->where(fn ($q) => $q->whereNull('status_code')->orWhere('status_code', '>=', 400));

        $logs = ApiLog::with('apiClient')
            ->when($clientId, fn ($q) => $q->where('api_client_id', $clientId))
            ->when($direction, fn ($q) => $q->where('direction', $direction))
            ->when($result === 'error', $isError)
            ->when($result === 'ok', fn ($q) => $q->whereBetween('status_code', [200, 399]))
            ->when($period === 'today', fn ($q) => $q->where('created_at', '>=', now()->startOfDay()))
            ->when(in_array($period, ['7', '30'], true), fn ($q) => $q->where('created_at', '>=', now()->subDays((int) $period)))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('endpoint', 'like', "%{$search}%")
                ->orWhere('error_code', 'like', "%{$search}%")))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $clients = ApiClient::orderBy('name')->get(['id', 'name']);
        $filtered = $clientId || $direction || $result || $period !== 'all' || $search !== '';

        return view('api-logs.index', compact('logs', 'clients', 'clientId', 'direction', 'result', 'period', 'search', 'filtered'));
    }
}