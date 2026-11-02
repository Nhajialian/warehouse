<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\ApiLog;
use App\Models\Product;
use App\Models\SyncEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * تست ارسال رویدادها به وب‌هوک فروشگاه.
 * Http::fake یعنی درخواست واقعی فرستاده نمی‌شود؛ جواب فروشگاه را خودمان شبیه‌سازی می‌کنیم.
 */
class WebhookSendTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const URL = 'http://store.test/api/warehouse/events';

    protected function setUp(): void
    {
        parent::setUp();

        ApiClient::where('name', 'online-store')->first()
            ->update(['webhook_url' => self::URL, 'webhook_token' => 'store-secret']);
    }

    private function changePrice(string $sku, int $price): void
    {
        Product::where('sku', $sku)->first()->update(['price' => $price]);
    }

    public function test_pending_event_is_sent_with_token_and_event_id(): void
    {
        Http::fake([self::URL => Http::response(['ok' => true], 200)]);
        $this->changePrice('DRK-001', 160000);
        $event = SyncEvent::sole();

        $this->artisan('sync:send')->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request->url() === self::URL
            && $request->hasHeader('Authorization', 'Bearer store-secret')
            && $request->hasHeader('X-Event-Id', (string) $event->id)
            && $request['event_id'] === $event->id
            && $request['event_type'] === 'product_updated'
            && $request['data']['price'] === 160000);

        $event->refresh();
        $this->assertSame('sent', $event->status);
        $this->assertNotNull($event->sent_at);
        $this->assertSame(1, $event->attempts);
    }

    public function test_failure_schedules_retry_after_one_minute(): void
    {
        Http::fake([self::URL => Http::response('error', 500)]);
        $this->changePrice('DRK-001', 160000);

        $this->artisan('sync:send');

        $event = SyncEvent::sole();
        $this->assertSame('pending', $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertSame('HTTP 500', $event->last_error);
        $this->assertEqualsWithDelta(now()->addMinute()->timestamp, $event->next_retry_at->timestamp, 2);

        // قبل از رسیدن زمان تلاش مجدد، دوباره فرستاده نمی‌شود
        $this->artisan('sync:send');
        Http::assertSentCount(1);
    }

    public function test_event_fails_after_five_attempts(): void
    {
        Http::fake([self::URL => Http::response('error', 503)]);
        $this->changePrice('DRK-001', 160000);

        foreach ([0, 1, 5, 15, 60] as $minutes) {
            $this->travel($minutes)->minutes();
            $this->artisan('sync:send');
        }

        $event = SyncEvent::sole();
        $this->assertSame('failed', $event->status);
        $this->assertSame(5, $event->attempts);
        Http::assertSentCount(5);
    }

    public function test_events_are_sent_in_order_and_wait_for_failed_one(): void
    {
        Http::fakeSequence(self::URL)
            ->push('down', 500)      // اولین تلاش رویداد اول: ناموفق
            ->push(['ok' => true])   // تلاش مجدد رویداد اول
            ->push(['ok' => true]);  // رویداد دوم

        $this->changePrice('DRK-001', 160000);
        $this->changePrice('DRK-001', 170000);
        [$first, $second] = SyncEvent::orderBy('id')->get();

        $this->artisan('sync:send');
        $this->assertSame('pending', $second->fresh()->status);   // دومی منتظر اولی ماند
        Http::assertSentCount(1);

        $this->travel(2)->minutes();
        $this->artisan('sync:send');

        $this->assertSame('sent', $first->fresh()->status);
        $this->assertSame('sent', $second->fresh()->status);

        // ترتیب دریافت در فروشگاه: اول ۱۶۰۰۰۰، بعد ۱۷۰۰۰۰
        $prices = Http::recorded()->map(fn ($pair) => $pair[0]['data']['price'])->all();
        $this->assertSame([160000, 160000, 170000], $prices);
    }

    public function test_unreachable_store_is_handled(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Connection refused'));
        $this->changePrice('DRK-001', 160000);

        $this->artisan('sync:send')->assertSuccessful();

        $event = SyncEvent::sole();
        $this->assertSame('pending', $event->status);
        $this->assertStringStartsWith('connection_error', $event->last_error);
    }

    public function test_outbound_requests_are_logged(): void
    {
        Http::fake([self::URL => Http::response(['ok' => true], 200)]);
        $this->changePrice('DRK-001', 160000);

        $this->artisan('sync:send');

        $log = ApiLog::where('direction', 'outbound')->sole();
        $this->assertSame(200, $log->status_code);
        $this->assertSame(self::URL, $log->endpoint);
        $this->assertNull($log->error_code);
    }

    public function test_store_webhook_command_sets_url_and_token(): void
    {
        $this->artisan('store:webhook', [
            'client' => 'online-store',
            'url' => 'http://192.168.1.20:8000/api/warehouse/events',
            'token' => 'new-token',
        ])->assertSuccessful();

        $client = ApiClient::where('name', 'online-store')->first();
        $this->assertSame('http://192.168.1.20:8000/api/warehouse/events', $client->webhook_url);
        $this->assertSame('new-token', $client->webhook_token);   // رمزگشایی خودکار
    }
}