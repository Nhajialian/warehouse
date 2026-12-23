<?php

namespace Tests\Feature;

use App\Models\BaleMessage;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * نوآوری: بات بله مدیر انبار — اتصال امن، گزارش‌ها و ثبت ورود کالا.
 * پیام‌های بله را با درخواست به وب‌هوک شبیه‌سازی می‌کنیم؛ جواب‌های بات در جدول bale_messages دیده می‌شود.
 */
class BaleBotTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const SECRET = 'test-webhook-secret-1234567890';
    private const CHAT = '2002';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.bale.token' => 'test-bot-token', 'services.bale.webhook_secret' => self::SECRET]);
        Http::preventStrayRequests();
        Http::fake(['tapi.bale.ai/*' => Http::response(['ok' => true, 'result' => []])]);
    }

    private function manager(): User
    {
        return User::where('email', 'manager@warehouse.test')->firstOrFail();
    }

    private function link(): void
    {
        $this->manager()->forceFill(['bale_chat_id' => self::CHAT])->save();
    }

    // پیام متنی کاربر به بات
    private function say(string $text, string $chat = self::CHAT)
    {
        return $this->postJson('/api/bale/webhook/'.self::SECRET, [
            'update_id' => random_int(1, 999999),
            'message' => ['message_id' => 1, 'chat' => ['id' => (int) $chat, 'type' => 'private'], 'from' => ['id' => (int) $chat], 'text' => $text],
        ])->assertOk();
    }

    // زدن دکمه شیشه‌ای
    private function press(string $data, string $chat = self::CHAT)
    {
        return $this->postJson('/api/bale/webhook/'.self::SECRET, [
            'update_id' => random_int(1, 999999),
            'callback_query' => ['id' => 'cb1', 'from' => ['id' => (int) $chat], 'message' => ['message_id' => 5, 'chat' => ['id' => (int) $chat]], 'data' => $data],
        ])->assertOk();
    }

    private function lastReply(string $chat = self::CHAT): BaleMessage
    {
        return BaleMessage::where('chat_id', $chat)->latest('id')->firstOrFail();
    }

    private function product(string $sku): Product
    {
        return Product::where('sku', $sku)->firstOrFail();
    }

    public function test_webhook_needs_the_secret(): void
    {
        $this->postJson('/api/bale/webhook/wrong-secret', ['message' => []])->assertNotFound();

        config(['services.bale.webhook_secret' => null]);
        $this->postJson('/api/bale/webhook/'.self::SECRET, ['message' => []])->assertNotFound();
    }

    public function test_unknown_chat_sees_no_warehouse_data(): void
    {
        $this->say('/low', '9999');

        $reply = $this->lastReply('9999');
        $this->assertStringContainsString('کد ۶ رقمی', $reply->text);
        $this->assertStringNotContainsString('FOD-002', $reply->text);

        $this->press('menu:low', '9999');
        $this->assertStringContainsString('وصل نیست', $this->lastReply('9999')->text);
    }

    public function test_manager_links_with_one_time_code_from_panel(): void
    {
        $this->actingAs($this->manager())->post(route('alerts.bale-code'))->assertSessionHas('bale_code');
        $code = session('bale_code');

        // فقط هش ذخیره شده و کد در صفحه یک بار دیده می‌شود
        $this->assertSame(hash('sha256', $code), $this->manager()->bale_link_code);
        $this->get(route('alerts.index'))->assertSee($code);
        $this->get(route('alerts.index'))->assertDontSee($code);

        // ارقام فارسی هم قبول است
        $this->say(strtr($code, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']));

        $manager = $this->manager();
        $this->assertSame(self::CHAT, $manager->bale_chat_id);
        $this->assertNull($manager->bale_link_code);
        $this->assertStringContainsString('وصل شد', $this->lastReply()->text);

        // کد یک‌بارمصرف است
        $this->say($code, '3003');
        $this->assertStringContainsString('کد اشتباه', $this->lastReply('3003')->text);
    }

    public function test_expired_code_and_guessing_are_rejected(): void
    {
        $this->actingAs($this->manager())->post(route('alerts.bale-code'));
        $code = session('bale_code');

        $this->travel(11)->minutes();
        $this->say($code);
        $this->assertNull($this->manager()->bale_chat_id);

        // کد تازه، ولی بعد از ۵ حدس اشتباه گفتگو تا ۱۰ دقیقه قفل است
        $this->post(route('alerts.bale-code'));
        $code = session('bale_code');
        foreach (range(1, 5) as $i) {
            $this->say($code === '111111' ? '222222' : '111111');
        }
        $this->say($code);
        $this->assertNull($this->manager()->bale_chat_id);
        $this->assertStringContainsString('تلاش‌های زیادی', $this->lastReply()->text);
    }

    public function test_operator_cannot_create_link_code(): void
    {
        $operator = User::where('email', 'operator@warehouse.test')->first();
        $this->actingAs($operator)->post(route('alerts.bale-code'))->assertForbidden();
    }

    public function test_linked_manager_can_view_low_stock_alerts_and_forecast(): void
    {
        $this->link();

        $this->say('/low');
        $this->assertStringContainsString('FOD-002', $this->lastReply()->text);

        $this->press('menu:alerts');
        $this->assertStringContainsString('کمبود موجودی', $this->lastReply()->text);

        // فروش ۱۰۰ عدد DRK-001 در ۳۰ روز → روزی ~۳.۳ عدد؛ ۲۰ عدد باقی‌مانده حدود ۶ روز
        app(StockService::class)->createDocument(
            'internal_use', [['product_id' => $this->product('DRK-001')->id, 'quantity' => 100]], $this->manager(), approveNow: true
        );
        $this->press('menu:forecast');
        $this->assertStringContainsString('پیش‌بینی', $this->lastReply()->text);
        $this->assertStringContainsString('DRK-001', $this->lastReply()->text);

        // پیام نامفهوم → منو
        $this->say('سلام');
        $this->assertSame('menu:low', $this->lastReply()->reply_markup['inline_keyboard'][0][0]['callback_data']);
    }

    public function test_receipt_from_bale_needs_confirmation_and_runs_once(): void
    {
        $this->link();
        $product = $this->product('FOD-002');

        // دکمه «ثبت ورود این کالا» ← تعداد ← تأیید
        $this->press('in:'.$product->id);
        $this->assertStringContainsString('چند عدد', $this->lastReply()->text);

        $this->say('50');
        $confirm = $this->lastReply();
        $this->assertStringContainsString('تأیید می‌کنید', $confirm->text);
        $this->assertSame(8, $product->fresh()->physical_stock);   // هنوز چیزی ثبت نشده

        $ok = $confirm->reply_markup['inline_keyboard'][0][0]['callback_data'];
        $this->press($ok);

        $document = InventoryTransaction::where('notes', 'ثبت از بات بله')->sole();
        $this->assertSame('approved', $document->status);
        $this->assertSame($this->manager()->id, $document->approved_by);
        $this->assertSame(58, $product->fresh()->physical_stock);
        $this->assertStringContainsString($document->document_number, $this->lastReply()->text);

        // زدن دوباره دکمه تأیید، سند دوم نمی‌سازد
        $this->press($ok);
        $this->assertSame(1, InventoryTransaction::where('notes', 'ثبت از بات بله')->count());
        $this->assertSame(58, $product->fresh()->physical_stock);
    }

    public function test_receipt_with_one_message_and_cancel(): void
    {
        $this->link();

        $this->say('ورود hyg-002 ۱۰');
        $confirm = $this->lastReply();
        $this->assertStringContainsString('HYG-002', $confirm->text);

        $this->press($confirm->reply_markup['inline_keyboard'][0][1]['callback_data']);   // انصراف
        $this->assertStringContainsString('لغو شد', $this->lastReply()->text);
        $this->press($confirm->reply_markup['inline_keyboard'][0][0]['callback_data']);   // تأیید بعد از انصراف
        $this->assertSame(15, $this->product('HYG-002')->physical_stock);

        $this->say('ورود NOPE-1 10');
        $this->assertStringContainsString('پیدا نشد', $this->lastReply()->text);
        $this->say('ورود HYG-002 0');
        $this->assertStringContainsString('بین ۱ و', $this->lastReply()->text);
    }

    public function test_deactivated_manager_loses_bot_access(): void
    {
        $this->link();
        $this->manager()->forceFill(['is_active' => false])->save();

        $this->say('/low');

        $this->assertNull($this->manager()->bale_chat_id);
        $this->assertStringNotContainsString('FOD-002', $this->lastReply()->text);
    }

    public function test_manager_can_unlink_from_panel(): void
    {
        $this->link();
        $this->actingAs($this->manager())->delete(route('alerts.bale-unlink'))->assertRedirect(route('alerts.index'));
        $this->assertNull($this->manager()->bale_chat_id);
    }

    public function test_forecast_does_not_count_outflow_before_the_first_calendar_day(): void
    {
        $now = now()->startOfDay()->addHours(12);
        $this->travelTo($now->copy()->subDays(29)->startOfDay()->subSecond());
        app(StockService::class)->createDocument(
            'internal_use', [['product_id' => $this->product('DRK-001')->id, 'quantity' => 100]], $this->manager(), approveNow: true
        );
        $this->travelTo($now);
        $this->link();
        $this->press('menu:forecast');
        $this->assertStringNotContainsString('DRK-001', $this->lastReply()->text);
    }
}
