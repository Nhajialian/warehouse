<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\ApiLog;
use App\Models\SyncEvent;
use App\Services\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebhookConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private ApiClient $client;
    private SyncService $sync;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->client = ApiClient::where('name', 'online-store')->sole();
        $this->client->update(['webhook_url' => 'https://store.test/hook', 'webhook_token' => 'test']);
        $this->sync = app(SyncService::class);
    }

    private function queueFor(ApiClient $client, int $available): SyncEvent
    {
        return $client->syncEvents()->create([
            'event_type' => SyncService::STOCK_CHANGED,
            'payload' => ['sku' => 'AUD-101', 'available_stock' => $available],
            'status' => 'pending',
        ]);
    }

    public function test_second_sender_cannot_duplicate_or_overtake_a_request_in_progress(): void
    {
        $first = $this->queueFor($this->client, 10);
        $second = $this->queueFor($this->client, 8);
        $ids = [];
        $inside = null;
        Http::fake(function (Request $request) use (&$ids, &$inside) {
            $ids[] = $request['event_id'];
            if (count($ids) === 1) {
                // فرستنده دوم در فاصله ارسال درخواست اول تا دریافت پاسخ اجرا می‌شود.
                $inside = $this->sync->sendPending();
            }

            return Http::response([], 200);
        });

        $this->artisan('sync:send')->assertSuccessful();
        $this->assertSame(0, $inside);
        $this->assertSame([$first->id, $second->id], $ids);
        $this->assertSame(2, ApiLog::where('direction', 'outbound')->count());
        foreach ([$first, $second] as $event) {
            $this->assertSame('sent', $event->refresh()->status);
            $this->assertSame(1, $event->attempts);
        }
    }

    public function test_other_store_can_send_while_first_is_busy(): void
    {
        $first = $this->queueFor($this->client, 10);
        $other = ApiClient::create([
            'name' => 'second-store', 'token_hash' => hash('sha256', 'second-test'),
            'webhook_url' => 'https://second.test/hook', 'webhook_token' => 'test', 'is_active' => true,
        ]);
        $second = $this->queueFor($other, 10);
        $inside = null;
        $ids = [];
        Http::fake(function (Request $request) use (&$inside, &$ids) {
            $ids[] = $request['event_id'];
            if (count($ids) === 1) {
                $inside = $this->sync->sendPending();
            }

            return Http::response([], 200);
        });

        $this->assertSame(1, $this->sync->sendPending());
        $this->assertSame(1, $inside);
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $ids);
        $this->assertSame(2, SyncEvent::where('status', 'sent')->count());
    }

    public function test_failed_request_releases_lock_and_respects_retry_delay_and_order(): void
    {
        $first = $this->queueFor($this->client, 10);
        $second = $this->queueFor($this->client, 8);
        Http::fakeSequence()->pushStatus(503)->pushStatus(200)->pushStatus(200);

        $this->assertSame(0, $this->sync->sendPending());
        $this->assertSame(0, $this->sync->sendPending());
        Http::assertSentCount(1);
        $this->assertSame(1, $first->refresh()->attempts);
        $this->assertSame(0, $second->refresh()->attempts);
        $this->travel(1)->minute();
        $this->assertSame(2, $this->sync->sendPending());
        $this->assertSame([$first->id, $first->id, $second->id],
            Http::recorded()->map(fn ($pair) => $pair[0]['event_id'])->all());
    }

    public function test_abandoned_lock_expires_without_marking_the_event_as_attempted(): void
    {
        $event = $this->queueFor($this->client, 10);
        Http::fake(['*' => Http::response([], 200)]);
        $lock = Cache::store('database')->lock('sync:send:client:'.$this->client->id, 120);
        $this->assertTrue($lock->get());
        $this->assertSame(0, $this->sync->sendPending());
        Http::assertNothingSent();
        $this->assertSame(0, $event->refresh()->attempts);
        $this->assertSame('pending', $event->status);
        $this->travel(121)->seconds();
        $this->assertSame(1, $this->sync->sendPending());
        $this->assertSame('sent', $event->refresh()->status);
        Http::assertSentCount(1);
    }
}
