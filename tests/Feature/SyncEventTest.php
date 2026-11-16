<?php

namespace Tests\Feature;

use App\Exceptions\StockOperationException;
use App\Models\ApiClient;
use App\Models\Category;
use App\Models\Product;
use App\Models\SyncEvent;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * تست ثبت رویدادهای همگام‌سازی (هنوز ارسال نمی‌شوند؛ فقط ثبت).
 */
class SyncEventTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private ApiClient $store;

    protected function setUp(): void
    {
        parent::setUp();

        // فروشگاه نمونه حالا آدرس وب‌هوک دارد، پس از این به بعد رویدادها برایش ثبت می‌شوند
        $this->store = ApiClient::where('name', 'online-store')->first();
        $this->store->update(['webhook_url' => 'http://store.test/api/warehouse/events', 'webhook_token' => 'secret']);
    }

    public function test_no_events_without_webhook_url(): void
    {
        $this->store->update(['webhook_url' => null]);

        Product::where('sku', 'DRK-001')->first()->update(['price' => 160000]);

        $this->assertSame(0, SyncEvent::count());
    }

    public function test_product_change_records_product_updated_with_full_data(): void
    {
        Product::where('sku', 'DRK-001')->first()->update(['price' => 160000]);

        $event = SyncEvent::sole();
        $this->assertSame('product_updated', $event->event_type);
        $this->assertSame('pending', $event->status);
        $this->assertSame($this->store->id, $event->api_client_id);
        $this->assertSame(160000, $event->payload['price']);
        $this->assertSame('DRK-001', $event->payload['sku']);
    }

    public function test_new_product_records_product_created(): void
    {
        $base = Product::where('sku', 'DRK-001')->first();
        Product::create([
            'sku' => 'DRK-009', 'name' => 'آب گازدار', 'price' => 200000,
            'category_id' => $base->category_id, 'unit_id' => $base->unit_id,
        ]);

        $this->assertSame('product_created', SyncEvent::sole()->event_type);
    }

    public function test_reservation_records_stock_changed(): void
    {
        app(ReservationService::class)->reserve($this->store, 'ORD-1', [['sku' => 'DRK-001', 'quantity' => 3]], 'k1');

        $event = SyncEvent::sole();
        $this->assertSame('stock_changed', $event->event_type);
        $this->assertSame(['sku' => 'DRK-001', 'available_stock' => 117], $event->payload);
    }

    public function test_finalize_does_not_record_because_available_stock_is_unchanged(): void
    {
        $service = app(ReservationService::class);
        $reservation = $service->reserve($this->store, 'ORD-1', [['sku' => 'DRK-001', 'quantity' => 3]], 'k1');
        $service->finalize($reservation);

        $this->assertSame(1, SyncEvent::count());   // فقط همان رویداد رزرو
    }

    public function test_failed_reservation_records_nothing(): void
    {
        try {
            app(ReservationService::class)->reserve($this->store, 'ORD-1', [['sku' => 'FOD-002', 'quantity' => 50]], 'k1');
        } catch (StockOperationException) {
        }

        // تغییر لغو شد (rollback) و رویدادی هم نماند
        $this->assertSame(0, SyncEvent::count());
    }

    public function test_adding_image_records_product_updated(): void
    {
        Product::where('sku', 'DRK-001')->first()->images()->create(['path' => 'products/drk-001-1.jpg']);

        $event = SyncEvent::sole();
        $this->assertSame('product_updated', $event->event_type);
        $this->assertCount(1, $event->payload['images']);
    }

    public function test_category_change_records_event_for_each_product(): void
    {
        Category::where('name', 'خوراکی')->first()->update(['is_active' => false]);

        $this->assertSame(3, SyncEvent::where('event_type', 'product_updated')->count());
        $this->assertFalse(SyncEvent::where('event_type', 'product_updated')->first()->payload['category']['is_active']);

        // خود دسته هم جدا و قبل از کالاهایش خبر داده می‌شود
        $first = SyncEvent::orderBy('id')->first();
        $this->assertSame('category_updated', $first->event_type);
        $this->assertSame('خوراکی', $first->payload['name']);
        $this->assertFalse($first->payload['is_active']);
    }

    public function test_category_without_products_is_still_sent(): void
    {
        $category = Category::create(['name' => 'دسته خالی', 'is_active' => true]);

        $created = SyncEvent::where('event_type', 'category_created')->sole();
        $this->assertSame($category->id, $created->payload['id']);
        $this->assertNull($created->product_id);

        $category->update(['is_active' => false]);

        $updated = SyncEvent::where('event_type', 'category_updated')->sole();
        $this->assertFalse($updated->payload['is_active']);
        $this->assertSame(0, SyncEvent::where('event_type', 'product_updated')->count());
    }
}