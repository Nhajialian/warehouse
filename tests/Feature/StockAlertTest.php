<?php

namespace Tests\Feature;

use App\Exceptions\StockOperationException;
use App\Models\ApiClient;
use App\Models\BaleMessage;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use App\Services\BaleService;
use App\Services\ReservationService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * نوآوری: هشدارهای تأمین موجودی (کمبود + تقاضای ازدست‌رفته) و صف پیام بله.
 * داده نمونه: DRK-001 موجودی ۱۲۰ (حداقل ۲۰)، FOD-002 موجودی ۸ (حداقل ۱۵)، HYG-002 موجودی ۱۵ (حداقل ۲۰).
 * Http::fake یعنی هیچ پیامی واقعاً به بله نمی‌رود.
 */
class StockAlertTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const CHAT = '1001';

    // بله در دسترس است یا نه (برای شبیه‌سازی قطعی)
    private bool $baleUp = true;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.bale.token' => 'test-bot-token']);
        Http::preventStrayRequests();
        Http::fake(['tapi.bale.ai/*' => fn () => $this->baleUp
            ? Http::response(['ok' => true, 'result' => []])
            : Http::response(['ok' => false, 'description' => 'Bad Gateway'], 502)]);

        // مدیر انبار حسابش را به بله وصل کرده
        $this->manager()->forceFill(['bale_chat_id' => self::CHAT])->save();
    }

    private function manager(): User
    {
        return User::where('email', 'manager@warehouse.test')->firstOrFail();
    }

    private function product(string $sku): Product
    {
        return Product::where('sku', $sku)->firstOrFail();
    }

    private function reserve(string $sku, int $quantity, string $key): void
    {
        $store = ApiClient::where('name', 'online-store')->firstOrFail();

        try {
            app(ReservationService::class)->reserve($store, 'ORD-'.$key, [['sku' => $sku, 'quantity' => $quantity]], $key);
        } catch (StockOperationException $e) {
            $this->assertSame('insufficient_stock', $e->errorCode);
        }
    }

    private function alert(string $sku, string $type): ?StockAlert
    {
        return StockAlert::open()->where('product_id', $this->product($sku)->id)->where('type', $type)->first();
    }

    private function receipt(string $sku, int $quantity): void
    {
        app(StockService::class)->createDocument(
            'purchase_receipt', [['product_id' => $this->product($sku)->id, 'quantity' => $quantity]], $this->manager(), approveNow: true
        );
    }

    public function test_seeded_low_products_already_have_open_alerts(): void
    {
        $this->assertNotNull($this->alert('FOD-002', StockAlert::LOW_STOCK));
        $this->assertNotNull($this->alert('HYG-002', StockAlert::LOW_STOCK));
        $this->assertNull($this->alert('DRK-001', StockAlert::LOW_STOCK));
    }

    public function test_rejected_reservation_creates_one_lost_demand_alert_and_one_message(): void
    {
        $this->reserve('FOD-002', 20, 'k1');   // ۸ موجود، ۲۰ خواست → ۱۲ کم

        $alert = $this->alert('FOD-002', StockAlert::LOST_DEMAND);
        $this->assertNotNull($alert);
        $this->assertSame(1, $alert->hits);
        $this->assertSame(12, $alert->lost_quantity);

        $message = BaleMessage::where('chat_id', self::CHAT)->sole();
        $this->assertStringContainsString('تقاضای ازدست‌رفته', $message->text);
        $this->assertStringContainsString('FOD-002', $message->text);
        $this->assertSame('in:'.$this->product('FOD-002')->id, $message->reply_markup['inline_keyboard'][0][0]['callback_data']);

        // تکرار: شمارنده بالا می‌رود ولی پیام تکراری نمی‌رود
        $this->reserve('FOD-002', 30, 'k2');
        $alert->refresh();
        $this->assertSame(2, $alert->hits);
        $this->assertSame(12 + 22, $alert->lost_quantity);
        $this->assertSame(1, BaleMessage::count());

        // رزرو رد شده هیچ تغییری در موجودی نمی‌دهد
        $this->assertSame(0, $this->product('FOD-002')->reserved_stock);
    }

    public function test_api_still_returns_409_when_alert_is_recorded(): void
    {
        $token = str_repeat('a', 64);
        ApiClient::where('name', 'online-store')->update(['token_hash' => hash('sha256', $token)]);

        $this->withToken($token)->withHeader('Idempotency-Key', 'api-1')
            ->postJson('/api/v1/reservations', ['order_id' => 'ORD-9', 'items' => [['sku' => 'FOD-002', 'quantity' => 50]]])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'insufficient_stock');

        $this->assertSame(42, $this->alert('FOD-002', StockAlert::LOST_DEMAND)->lost_quantity);
    }

    public function test_reaching_min_stock_alerts_once(): void
    {
        $this->reserve('DRK-001', 100, 'k1');   // قابل فروش ۲۰ = حداقل
        $this->assertNotNull($this->alert('DRK-001', StockAlert::LOW_STOCK));
        $this->assertStringContainsString('کمبود موجودی', BaleMessage::sole()->text);

        $this->reserve('DRK-001', 5, 'k2');     // باز هم کمتر؛ هشدار باز هست → پیام تازه نه
        $this->assertSame(1, StockAlert::open()->where('product_id', $this->product('DRK-001')->id)->count());
        $this->assertSame(1, BaleMessage::count());
    }

    public function test_raising_min_stock_in_product_form_alerts(): void
    {
        $product = $this->product('DRK-001');   // ۱۲۰ عدد، حداقل ۲۰
        $data = [
            'name' => $product->name, 'brand' => $product->brand, 'category_id' => $product->category_id,
            'unit_id' => $product->unit_id, 'short_description' => $product->short_description,
            'description' => $product->description, 'price' => (int) $product->price,
            'discount_percent' => $product->discount_percent, 'min_stock' => 150, 'is_active' => 1,
        ];

        $this->actingAs($this->manager())->put(route('products.update', $product), $data)
            ->assertRedirect(route('products.index'));

        $this->assertNotNull($this->alert('DRK-001', StockAlert::LOW_STOCK));
        $this->assertStringContainsString('DRK-001', BaleMessage::sole()->text);

        // ذخیره دوباره، پیام تکراری نمی‌فرستد
        $this->put(route('products.update', $product), $data + ['name' => $product->name.' ۲']);
        $this->assertSame(1, BaleMessage::count());
    }

    public function test_receipt_resolves_alerts(): void
    {
        $this->reserve('FOD-002', 20, 'k1');

        $this->receipt('FOD-002', 100);   // ۱۰۸ > حداقل ۱۵

        $this->assertNull($this->alert('FOD-002', StockAlert::LOST_DEMAND));
        $this->assertNull($this->alert('FOD-002', StockAlert::LOW_STOCK));
        $this->assertSame(2, StockAlert::where('product_id', $this->product('FOD-002')->id)->whereNotNull('resolved_at')->count());
    }

    public function test_small_receipt_keeps_low_stock_alert_open(): void
    {
        $this->receipt('HYG-002', 2);   // ۱۷ هنوز ≤ حداقل ۲۰
        $this->assertNotNull($this->alert('HYG-002', StockAlert::LOW_STOCK));
    }

    public function test_without_bot_token_alerts_are_kept_but_nothing_is_queued(): void
    {
        config(['services.bale.token' => null]);

        $this->reserve('FOD-002', 20, 'k1');

        $this->assertNotNull($this->alert('FOD-002', StockAlert::LOST_DEMAND));
        $this->assertSame(0, BaleMessage::count());
    }

    public function test_unlinked_or_inactive_managers_get_nothing(): void
    {
        $this->manager()->forceFill(['is_active' => false])->save();
        $this->reserve('FOD-002', 20, 'k1');
        $this->assertSame(0, BaleMessage::count());
    }

    public function test_failed_send_is_retried_later_without_leaking_token(): void
    {
        $message = app(BaleService::class)->queue(self::CHAT, 'سلام');

        $this->baleUp = false;
        $this->assertSame(0, app(BaleService::class)->sendPending());

        $message->refresh();
        $this->assertSame('pending', $message->status);
        $this->assertSame(1, $message->attempts);
        $this->assertTrue($message->next_retry_at->isFuture());
        $this->assertStringNotContainsString('test-bot-token', $message->last_error);

        // قبل از زمان تلاش بعدی فرستاده نمی‌شود؛ بعدش بله سالم است و می‌رسد
        $this->travel(2)->minutes();
        $this->baleUp = true;
        $this->assertSame(1, app(BaleService::class)->sendPending());
        $this->assertSame('sent', $message->fresh()->status);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/bottest-bot-token/sendMessage')
            && $request['chat_id'] === self::CHAT && $request['text'] === 'سلام');
    }

    public function test_only_manager_sees_alerts_page(): void
    {
        $this->actingAs($this->manager())->get(route('alerts.index'))
            ->assertOk()->assertSee('FOD-002')->assertSee('وصل است');

        foreach (['operator@warehouse.test', 'admin@warehouse.test'] as $email) {
            $this->actingAs(User::where('email', $email)->first())->get(route('alerts.index'))->assertForbidden();
        }
    }
}
