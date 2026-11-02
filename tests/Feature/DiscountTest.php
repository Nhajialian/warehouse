<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\InventoryTransactionItem;
use App\Models\Product;
use App\Models\SyncEvent;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * تست تخفیف درصدی کالا. DRK-001 قیمت پایه ۱۵۰٬۰۰۰ ریال دارد.
 */
class DiscountTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private string $token = 'test-token-for-online-store-0000000000000000000000000000000000';

    protected function setUp(): void
    {
        parent::setUp();

        ApiClient::create([
            'name' => 'test-store',
            'token_hash' => hash('sha256', $this->token),
            'is_active' => true,
        ]);
    }

    private function product(): Product
    {
        return Product::where('sku', 'DRK-001')->first();
    }

    public function test_product_without_discount_has_final_price_equal_to_price(): void
    {
        $this->assertSame(0, $this->product()->discount_percent);
        $this->assertSame(150000, $this->product()->final_price);
    }

    public function test_final_price_is_calculated_from_discount(): void
    {
        $this->product()->update(['discount_percent' => 10]);

        $this->assertSame(135000, $this->product()->final_price);
    }

    public function test_final_price_is_rounded_to_whole_rials(): void
    {
        $this->product()->update(['price' => 99999, 'discount_percent' => 15]);

        // ۹۹٬۹۹۹ × ۰٫۸۵ = ۸۴٬۹۹۹٫۱۵ ← ۸۴٬۹۹۹
        $this->assertSame(84999, $this->product()->final_price);
    }

    public function test_api_returns_discount_and_final_price(): void
    {
        $this->product()->update(['discount_percent' => 10]);

        $this->withToken($this->token)->getJson('/api/v1/products/DRK-001')
            ->assertOk()
            ->assertJsonPath('data.price', 150000)
            ->assertJsonPath('data.discount_percent', 10)
            ->assertJsonPath('data.final_price', 135000);
    }

    public function test_changing_discount_records_product_updated(): void
    {
        ApiClient::where('name', 'online-store')->update(['webhook_url' => 'http://store.test/events']);

        $this->product()->update(['discount_percent' => 20]);

        $event = SyncEvent::sole();
        $this->assertSame('product_updated', $event->event_type);
        $this->assertSame(20, $event->payload['discount_percent']);
        $this->assertSame(120000, $event->payload['final_price']);
    }

    public function test_removing_discount_records_product_updated(): void
    {
        $this->product()->update(['discount_percent' => 20]);
        ApiClient::where('name', 'online-store')->update(['webhook_url' => 'http://store.test/events']);

        $this->product()->update(['discount_percent' => 0]);

        $event = SyncEvent::sole();
        $this->assertSame(0, $event->payload['discount_percent']);
        $this->assertSame(150000, $event->payload['final_price']);
    }

    public function test_online_sale_document_records_discounted_price(): void
    {
        $this->product()->update(['discount_percent' => 10]);
        $client = ApiClient::where('name', 'test-store')->first();

        $service = app(ReservationService::class);
        $service->finalize($service->reserve($client, 'ORD-1', [['sku' => 'DRK-001', 'quantity' => 2]], 'k1'));

        // در سند فروش اینترنتی، قیمت واقعی فروش (بعد از تخفیف) ثبت می‌شود
        $item = InventoryTransactionItem::latest('id')->first();
        $this->assertEquals(135000, $item->unit_price);
    }
}