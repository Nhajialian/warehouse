<?php

namespace App\Http\Controllers;

use App\Http\Requests\ApiClientRequest;
use App\Models\ApiClient;
use App\Models\ApiLog;
use App\Models\SyncEvent;
use App\Support\Fa;
use Illuminate\Support\Str;

/**
 * سامانه‌های متصل (مثل سایت فروشگاه) — فقط مدیر سیستم.
 *
 * دو طرف ارتباط:
 *  - توکن API: سامانه متصل با آن به انبار درخواست می‌فرستد. فقط هش آن ذخیره می‌شود،
 *    پس فقط یک بار (هنگام ساختن یا تعویض) نمایش داده می‌شود.
 *  - وب‌هوک: آدرس و توکنی که انبار با آن تغییرات کالا و موجودی را برای سامانه متصل می‌فرستد.
 */
class ApiClientController extends Controller
{
    public function index()
    {
        $today = now()->startOfDay();

        $clients = ApiClient::query()
            ->withCount([
                'logs as requests_today' => fn ($q) => $q->where('created_at', '>=', $today),
                'logs as errors_today' => fn ($q) => $q->where('created_at', '>=', $today)
                    ->where(fn ($q) => $q->whereNull('status_code')->orWhere('status_code', '>=', 400)),
                'syncEvents as pending_events' => fn ($q) => $q->where('status', 'pending'),
                'syncEvents as failed_events' => fn ($q) => $q->where('status', 'failed'),
                'reservations as active_reservations' => fn ($q) => $q->where('status', 'active'),
            ])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        // آخرین خطای ارسال هر سامانه (برای نمایش زیر کارت همان سامانه)
        $lastErrors = SyncEvent::whereIn('id', SyncEvent::selectRaw('MAX(id)')
            ->where('status', 'failed')->groupBy('api_client_id'))
            ->get()->keyBy('api_client_id');

        $todayLogs = ApiLog::where('created_at', '>=', $today);
        $stats = [
            'requests' => (clone $todayLogs)->count(),
            'errors' => (clone $todayLogs)->where(fn ($q) => $q->whereNull('status_code')->orWhere('status_code', '>=', 400))->count(),
            'avg' => (int) round((clone $todayLogs)->avg('duration_ms') ?? 0),
            'pending' => SyncEvent::where('status', 'pending')->count(),
        ];

        return view('api-clients.index', compact('clients', 'lastErrors', 'stats'));
    }

    public function create()
    {
        $client = new ApiClient(['is_active' => true]);

        return view('api-clients.create', compact('client'));
    }

    // ساختن سامانه متصل همراه با توکن API تازه
    public function store(ApiClientRequest $request)
    {
        $token = $this->newToken();

        $client = ApiClient::create([
            'name' => $request->validated('name'),
            'token_hash' => hash('sha256', $token),
            'webhook_url' => $request->validated('webhook_url'),
            'webhook_token' => $request->validated('webhook_token'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return $this->showTokenOnce($client, $token, __('سامانه «:name» ساخته شد.', ['name' => $client->name]));
    }

    public function edit(ApiClient $apiClient)
    {
        return view('api-clients.edit', ['client' => $apiClient]);
    }

    public function update(ApiClientRequest $request, ApiClient $apiClient)
    {
        $data = [
            'name' => $request->validated('name'),
            'is_active' => $request->boolean('is_active'),
        ];

        if ($request->boolean('clear_webhook')) {
            // قطع ارسال تغییرات؛ رویدادهای در صف هم دیگر لازم نیستند
            $data['webhook_url'] = null;
            $data['webhook_token'] = null;
            $apiClient->syncEvents()->where('status', 'pending')->update(['status' => 'failed', 'last_error' => 'webhook_removed']);
        } else {
            $data['webhook_url'] = $request->validated('webhook_url');
            // توکن خالی یعنی «همان توکن قبلی بماند» (توکن رمزنگاری‌شده در فرم نمایش داده نمی‌شود)
            if ($request->validated('webhook_token')) {
                $data['webhook_token'] = $request->validated('webhook_token');
            }
        }

        $apiClient->update($data);

        return redirect()->route('api-clients.index')
            ->with('success', __('تغییرات سامانه «:name» ذخیره شد.', ['name' => $apiClient->name]))
            ->with('highlight', $apiClient->id);
    }

    // توکن API تازه؛ توکن قبلی همان لحظه از کار می‌افتد
    public function regenerateToken(ApiClient $apiClient)
    {
        $token = $this->newToken();
        $apiClient->update(['token_hash' => hash('sha256', $token)]);

        return $this->showTokenOnce($apiClient, $token, __('توکن تازه برای «:name» ساخته شد؛ توکن قبلی دیگر کار نمی‌کند.', ['name' => $apiClient->name]));
    }

    // قطع یا وصل کردن دسترسی سامانه (بدون عوض کردن توکن)
    public function toggle(ApiClient $apiClient)
    {
        $apiClient->update(['is_active' => ! $apiClient->is_active]);

        $message = $apiClient->is_active
            ? __('دسترسی «:name» دوباره برقرار شد.', ['name' => $apiClient->name])
            : __('دسترسی «:name» قطع شد؛ درخواست‌هایش با خطای ۴۰۳ رد می‌شوند.', ['name' => $apiClient->name]);

        return redirect()->route('api-clients.index')->with('success', $message)->with('highlight', $apiClient->id);
    }

    // رویدادهای ناموفق دوباره در صف ارسال قرار می‌گیرند (مثلاً بعد از رفع مشکل سایت مقابل)
    public function retryFailed(ApiClient $apiClient)
    {
        $count = $apiClient->syncEvents()
            ->where('status', 'failed')
            ->where(fn ($q) => $q->whereNull('last_error')->orWhere('last_error', '!=', 'webhook_removed'))
            ->update(['status' => 'pending', 'attempts' => 0, 'next_retry_at' => null]);

        return redirect()->route('api-clients.index')
            ->with('success', __(':n رویداد دوباره در صف ارسال قرار گرفت؛ حداکثر تا یک دقیقه دیگر ارسال می‌شود.', ['n' => Fa::number($count)]))
            ->with('highlight', $apiClient->id);
    }

    private function newToken(): string
    {
        return Str::random(64);
    }

    // توکن فقط در همین یک پاسخ نمایش داده می‌شود؛ در دیتابیس فقط هش آن هست
    private function showTokenOnce(ApiClient $client, string $token, string $message)
    {
        return redirect()->route('api-clients.index')
            ->with('success', $message)
            ->with('new_token', ['client' => $client->name, 'token' => $token])
            ->with('highlight', $client->id);
    }
}