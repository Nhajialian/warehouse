<?php

namespace Tests\Feature;

use App\Exceptions\StockOperationException;
use App\Models\Product;
use App\Models\User;
use App\Services\ReservationService;
use App\Services\StockService;
use App\Models\ApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InactiveCategoryTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function product(string $sku): Product
    {
        return Product::where('sku', $sku)->firstOrFail();
    }

    private function manager(): User
    {
        return User::where('email', 'manager@warehouse.test')->firstOrFail();
    }

    public function test_category_toggle_cascades_and_keeps_individually_disabled_products_off(): void
    {
        $this->product('DRK-002')->update(['is_active' => false]);   // جداگانه غیرفعال
        $category = $this->product('DRK-001')->category;

        $category->update(['is_active' => false]);

        $this->assertFalse($this->product('DRK-001')->is_active);
        $this->assertFalse($this->product('DRK-002')->is_active);

        $category->update(['is_active' => true]);

        $this->assertTrue($this->product('DRK-001')->is_active);
        $this->assertFalse($this->product('DRK-002')->is_active);
    }

    public function test_receipt_and_sale_are_blocked_for_inactive_product(): void
    {
        $product = $this->product('DRK-001');
        $product->category->update(['is_active' => false]);

        foreach (['purchase_receipt', 'offline_sale'] as $type) {
            try {
                app(StockService::class)->createDocument($type, [['product_id' => $product->id, 'quantity' => 1]], $this->manager());
                $this->fail("سند {$type} نباید ثبت شود");
            } catch (StockOperationException $e) {
                $this->assertSame('inactive_product', $e->errorCode);
            }
        }

        $this->assertSame(120, $this->product('DRK-001')->physical_stock);
    }

    public function test_stock_corrections_stay_open_for_inactive_product(): void
    {
        $product = $this->product('DRK-001');
        $product->category->update(['is_active' => false]);
        $stock = app(StockService::class);

        foreach (['damage', 'internal_use', 'transfer_out', 'adjustment_decrease', 'adjustment_increase'] as $type) {
            $stock->createDocument($type, [['product_id' => $product->id, 'quantity' => 1]], $this->manager(), approveNow: true);
        }

        $this->assertSame(117, $this->product('DRK-001')->physical_stock);   // ۳ خروج و ۱ کاهش و ۱ افزایش
        $this->assertFalse($this->product('DRK-001')->is_active);
    }

    public function test_pending_document_cannot_be_approved_after_deactivation(): void
    {
        $product = $this->product('DRK-001');
        $stock = app(StockService::class);
        $document = $stock->createDocument('purchase_receipt', [['product_id' => $product->id, 'quantity' => 5]], $this->manager());

        $product->category->update(['is_active' => false]);

        try {
            $stock->approve($document, $this->manager());
            $this->fail('تأیید نباید ممکن باشد');
        } catch (StockOperationException $e) {
            $this->assertSame('inactive_product', $e->errorCode);
        }

        $this->assertSame(120, $this->product('DRK-001')->physical_stock);
    }

    public function test_existing_reservation_can_still_be_finalized(): void
    {
        $service = app(ReservationService::class);
        $reservation = $service->reserve(ApiClient::where('name', 'online-store')->firstOrFail(), 'ORD-1', [['sku' => 'DRK-001', 'quantity' => 3]], 'k1');

        $this->product('DRK-001')->category->update(['is_active' => false]);

        $this->assertSame('finalized', $service->finalize($reservation)->status);
        $this->assertSame(117, $this->product('DRK-001')->physical_stock);
    }
}
