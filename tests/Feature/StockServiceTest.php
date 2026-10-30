<?php

namespace Tests\Feature;

use App\Exceptions\StockOperationException;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private StockService $stock;
    private User $manager;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stock = app(StockService::class);
        $this->manager = User::factory()->withRole('warehouse_manager')->create();

        // یک کالای تازه با موجودی صفر، جدا از داده‌های نمونه
        $this->product = Product::create([
            'sku' => 'TEST-STOCK',
            'name' => 'کالای تست موجودی',
            'price' => 1000,
            'category_id' => Category::firstOrFail()->id,
            'unit_id' => Unit::firstOrFail()->id,
        ]);
    }

    // کمکی: کالا را به موجودی مشخص می‌رساند (از راه درست: سند ورود + تأیید)
    private function receive(int $quantity): void
    {
        $doc = $this->stock->createDocument('purchase_receipt', [
            ['product_id' => $this->product->id, 'quantity' => $quantity],
        ], $this->manager);

        $this->stock->approve($doc, $this->manager);
    }

    private function issue(int $quantity, string $type = 'internal_use')
    {
        $doc = $this->stock->createDocument($type, [
            ['product_id' => $this->product->id, 'quantity' => $quantity],
        ], $this->manager);

        return $doc->status === 'approved' ? $doc : $this->stock->approve($doc, $this->manager);
    }

    public function test_receipt_waits_for_approval_and_does_not_change_stock(): void
    {
        $doc = $this->stock->createDocument('purchase_receipt', [
            ['product_id' => $this->product->id, 'quantity' => 10],
        ], $this->manager);

        $this->assertSame('pending_approval', $doc->status);
        $this->assertStringStartsWith('WH-', $doc->document_number);
        $this->assertSame(0, $this->product->fresh()->physical_stock);
        $this->assertSame(0, StockMovement::where('product_id', $this->product->id)->count());
    }

    public function test_approved_receipt_increases_stock_and_records_movement(): void
    {
        $this->receive(10);

        $this->assertSame(10, $this->product->fresh()->physical_stock);

        $movement = StockMovement::where('product_id', $this->product->id)->sole();
        $this->assertSame('receipt', $movement->movement_type);
        $this->assertSame(10, (int) $movement->on_hand_change);
        $this->assertSame(10, (int) $movement->on_hand_after);
    }

    public function test_approved_issue_decreases_stock_and_records_movement(): void
    {
        $this->receive(10);
        $this->issue(3);

        $this->assertSame(7, $this->product->fresh()->physical_stock);

        $movement = StockMovement::where('product_id', $this->product->id)
            ->where('movement_type', 'issue')->sole();
        $this->assertSame(-3, (int) $movement->on_hand_change);
        $this->assertSame(7, (int) $movement->on_hand_after);
    }

    public function test_type_without_approval_is_applied_immediately(): void
    {
        $this->receive(10);

        $doc = $this->issue(4, 'online_sale');   // فروش اینترنتی تأیید لازم ندارد

        $this->assertSame('approved', $doc->status);
        $this->assertSame(6, $this->product->fresh()->physical_stock);
    }

    public function test_issue_more_than_stock_is_rejected_and_nothing_changes(): void
    {
        $this->receive(5);

        try {
            $this->issue(6);
            $this->fail('باید خطای موجودی ناکافی رخ می‌داد');
        } catch (StockOperationException $e) {
            $this->assertSame('insufficient_stock', $e->errorCode);
        }

        $this->assertSame(5, $this->product->fresh()->physical_stock);
        $this->assertSame(0, StockMovement::where('movement_type', 'issue')
            ->where('product_id', $this->product->id)->count());
    }

    public function test_issue_cannot_use_reserved_stock(): void
    {
        $this->receive(10);
        // شبیه‌سازی: ۸ عدد برای سفارش‌های فروشگاه رزرو شده؛ پس فقط ۲ عدد قابل فروش است
        $this->product->fresh()->forceFill(['reserved_stock' => 8])->save();

        $this->expectException(StockOperationException::class);

        $this->issue(3);
    }

    public function test_document_cannot_be_approved_twice(): void
    {
        $doc = $this->stock->createDocument('purchase_receipt', [
            ['product_id' => $this->product->id, 'quantity' => 10],
        ], $this->manager);

        $this->stock->approve($doc, $this->manager);

        try {
            $this->stock->approve($doc, $this->manager);
            $this->fail('تأیید دوباره نباید ممکن باشد');
        } catch (StockOperationException $e) {
            $this->assertSame('invalid_status', $e->errorCode);
        }

        $this->assertSame(10, $this->product->fresh()->physical_stock);   // دوبار اضافه نشده
    }

    public function test_rejected_document_does_not_change_stock(): void
    {
        $doc = $this->stock->createDocument('purchase_receipt', [
            ['product_id' => $this->product->id, 'quantity' => 10],
        ], $this->manager);

        $rejected = $this->stock->reject($doc, $this->manager, 'تعداد اشتباه است');

        $this->assertSame('rejected', $rejected->status);
        $this->assertSame(0, $this->product->fresh()->physical_stock);
    }

    public function test_invalid_items_are_rejected(): void
    {
        $this->expectException(StockOperationException::class);

        $this->stock->createDocument('purchase_receipt', [
            ['product_id' => $this->product->id, 'quantity' => 0],
        ], $this->manager);
    }
}