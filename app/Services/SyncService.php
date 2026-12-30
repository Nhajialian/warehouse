<?php

namespace App\Services;

use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Models\ApiClient;
use App\Models\ApiLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\SyncEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * همگام‌سازی با فروشگاه از طریق جدول sync_events، در دو مرحله جدا:
 *
 * ۱) ثبت (record): در همان تراکنشی که کالا یا موجودی را تغییر داده؛ پس اگر تغییر لغو شود
 *    (rollback)، رویداد هم ثبت نمی‌شود و اگر ذخیره شود، رویدادش هم حتماً ذخیره شده است.
 * ۲) ارسال (sendPending): جداگانه و هر دقیقه با دستور sync:send؛ اگر فروشگاه جواب ندهد،
 *    با فاصله ۱، ۵، ۱۵ و ۶۰ دقیقه دوباره تلاش می‌شود و بعد از ۵ تلاش «ناموفق» می‌ماند.
 */
class SyncService
{
    public const PRODUCT_CREATED = 'product_created';
    public const PRODUCT_UPDATED = 'product_updated';
    public const STOCK_CHANGED = 'stock_changed';
    public const CATEGORY_CREATED = 'category_created';
    public const CATEGORY_UPDATED = 'category_updated';

    // فاصله تلاش‌های مجدد (دقیقه) بعد از تلاش ناموفق ۱، ۲، ۳ و ۴؛ تلاش پنجم آخرین است
    private const RETRY_DELAYS = [1, 5, 15, 60];
    public const MAX_ATTEMPTS = 5;

    // هر قفل فقط یک درخواست ۱۰ ثانیه‌ای را پوشش می‌دهد و در صورت قطع فرایند منقضی می‌شود.
    private const SEND_LOCK_SECONDS = 120;

    // ستون‌های موجودی؛ تغییر فقط این‌ها یعنی «تغییر موجودی»، نه «تغییر اطلاعات کالا»
    private const STOCK_FIELDS = ['physical_stock', 'reserved_stock'];

    /**
     * از رویداد updated مدل Product صدا زده می‌شود و تصمیم می‌گیرد چه رویدادی ثبت شود.
     */
    public function productUpdated(Product $product): void
    {
        $changed = array_diff(array_keys($product->getChanges()), ['updated_at']);
        $infoChanged = array_diff($changed, self::STOCK_FIELDS);

        // فیلدهای اطلاعاتی عوض شده‌اند، یا فقط updated_at (یعنی تصویر/مشخصات/دسته عوض شده)
        if (empty($changed) || ! empty($infoChanged)) {
            $this->record($product, self::PRODUCT_UPDATED);

            return;
        }

        // فقط موجودی عوض شده: فقط وقتی خبر بده که «قابل فروش» تغییر کرده باشد.
        // (مثلاً در نهایی‌سازی رزرو، فیزیکی و رزروشده هر دو کم می‌شوند و قابل فروش ثابت می‌ماند)
        $before = $product->getOriginal('physical_stock') - $product->getOriginal('reserved_stock');

        if ($before !== $product->available_stock) {
            $this->record($product, self::STOCK_CHANGED);
        }
    }

    /**
     * برای هر فروشگاهی که آدرس وب‌هوک دارد، یک رویداد «در انتظار ارسال» ثبت می‌کند.
     */
    public function record(Product $product, string $type): void
    {
        $this->store($type, $product->id, fn () => $this->payload($product, $type));
    }

    /**
     * رویداد دسته‌بندی (ساخته یا عوض شدن)؛ حتی اگر دسته هیچ کالایی نداشته باشد به فروشگاه می‌رسد.
     * داده رویداد دقیقاً همان شکلی است که GET /api/v1/categories برای هر دسته برمی‌گرداند.
     */
    public function recordCategory(Category $category, string $type): void
    {
        $this->store($type, null, fn () => json_decode(json_encode(new CategoryResource($category->fresh())), true));
    }

    // برای هر فروشگاهی که آدرس وب‌هوک دارد، یک رویداد «در انتظار ارسال» ثبت می‌شود
    private function store(string $type, ?int $productId, callable $payload): void
    {
        $clients = ApiClient::where('is_active', true)->whereNotNull('webhook_url')->get();

        if ($clients->isEmpty()) {
            return;   // هنوز فروشگاهی برای دریافت تغییرات تعریف نشده
        }

        $data = $payload();

        foreach ($clients as $client) {
            SyncEvent::create([
                'api_client_id' => $client->id,
                'event_type' => $type,
                'product_id' => $productId,
                'payload' => $data,
                'status' => 'pending',
            ]);
        }
    }

    private function payload(Product $product, string $type): array
    {
        if ($type === self::STOCK_CHANGED) {
            return ['sku' => $product->sku, 'available_stock' => $product->available_stock];
        }

        // اطلاعات کامل کالا، دقیقاً با همان شکلی که GET /api/v1/products برمی‌گرداند
        $fresh = Product::with(['category', 'unit', 'images', 'specifications'])->find($product->id);

        return json_decode(json_encode(new ProductResource($fresh)), true);
    }

    /**
     * رویدادهای ناموفق را دوباره در صف می‌گذارد، با داده «فعلی».
     * ممکن است بعد از شکست آن‌ها خبر تازه‌تری رسیده باشد؛ ارسال داده قدیمی،
     * عدد یا اطلاعات فروشگاه را به عقب برمی‌گرداند.
     */
    public function requeueFailed(ApiClient $client): int
    {
        return DB::transaction(function () use ($client) {
            $events = $client->syncEvents()
                ->where('status', 'failed')
                ->where(fn ($q) => $q->whereNull('last_error')->orWhere('last_error', '!=', 'webhook_removed'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($events as $event) {
                $event->update([
                    'payload' => $this->currentPayload($event) ?? $event->payload,
                    'status' => 'pending',
                    'attempts' => 0,
                    'next_retry_at' => null,
                ]);
            }

            return $events->count();
        });
    }

    private function currentPayload(SyncEvent $event): ?array
    {
        if ($event->product_id) {
            $product = Product::find($event->product_id);

            return $product ? $this->payload($product, $event->event_type) : null;
        }

        if (in_array($event->event_type, [self::CATEGORY_CREATED, self::CATEGORY_UPDATED], true)) {
            $category = Category::find($event->payload['id'] ?? null);

            return $category ? json_decode(json_encode(new CategoryResource($category)), true) : null;
        }

        return null;
    }

    /**
     * رویدادهای «در انتظار» را برای فروشگاه‌ها ارسال می‌کند. خروجی: تعداد رویدادهای ارسال‌شده.
     *
     * تا وقتی رویداد در انتظار تلاش مجدد است، رویدادهای بعدی آن فروشگاه منتظر می‌مانند.
     * در صورت گم شدن پاسخ، گیرنده باید ارسال مجدد همان event_id را تشخیص دهد.
     */
    public function sendPending(int $limitPerClient = 50): int
    {
        $sent = 0;

        $clients = ApiClient::where('is_active', true)->whereNotNull('webhook_url')->get();

        foreach ($clients as $client) {
            for ($i = 0; $i < $limitPerClient; $i++) {
                // اجرای دستی و زمان‌بند پیش از انتخاب رویداد، قفل مشترک همان فروشگاه را می‌گیرند.
                $lock = Cache::store('database')->lock('sync:send:client:'.$client->id, self::SEND_LOCK_SECONDS);
                $delivered = $lock->get(function () use ($client): bool {
                    $event = SyncEvent::where('api_client_id', $client->id)
                        ->where('status', 'pending')
                        ->orderBy('id')
                        ->first();

                    if (! $event || $event->next_retry_at?->isFuture()) {
                        return false;
                    }

                    return $this->send($client, $event);
                });

                if (! $delivered) {
                    break;
                }

                $sent++;
            }
        }

        return $sent;
    }

    /**
     * ارسال یک رویداد. true یعنی فروشگاه با کد 2xx تأیید کرد.
     */
    private function send(ApiClient $client, SyncEvent $event): bool
    {
        $start = microtime(true);
        $status = null;
        $error = null;

        try {
            $response = Http::withToken($client->webhook_token)
                ->withHeaders(['X-Event-Id' => (string) $event->id])
                ->acceptJson()
                ->timeout(10)
                ->post($client->webhook_url, [
                    'event_id' => $event->id,
                    'event_type' => $event->event_type,
                    'occurred_at' => $event->created_at->toIso8601ZuluString(),
                    'data' => $event->payload,
                ]);

            $status = $response->status();
            if (! $response->successful()) {
                $error = "HTTP {$status}";
            }
        } catch (Throwable $e) {
            $error = 'connection_error: '.mb_substr($e->getMessage(), 0, 200);   // پاسخ نداد / در دسترس نبود
        }

        // ثبت در لاگ API (جهت: خروجی)
        ApiLog::create([
            'api_client_id' => $client->id,
            'direction' => 'outbound',
            'method' => 'POST',
            'endpoint' => mb_substr($client->webhook_url, 0, 500),
            'status_code' => $status,
            'duration_ms' => (int) round((microtime(true) - $start) * 1000),
            'error_code' => $error ? ($status ? 'webhook_http_error' : 'webhook_unreachable') : null,
        ]);

        if ($error === null) {
            $event->update([
                'status' => 'sent',
                'sent_at' => now(),
                'attempts' => $event->attempts + 1,
                'last_error' => null,
            ]);

            return true;
        }

        $attempts = $event->attempts + 1;
        $failed = $attempts >= self::MAX_ATTEMPTS;

        $event->update([
            'attempts' => $attempts,
            'last_error' => $error,
            // بعد از ۵ تلاش: «ناموفق» برای بررسی مدیر سیستم؛ وگرنه زمان تلاش بعدی
            'status' => $failed ? 'failed' : 'pending',
            'next_retry_at' => $failed ? null : now()->addMinutes(self::RETRY_DELAYS[$attempts - 1]),
        ]);

        return false;
    }
}
