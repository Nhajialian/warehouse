<?php

namespace Tests\Feature;

use App\Exceptions\StockOperationException;
use App\Models\ApiClient;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Services\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * داده نمونه (از Seederها): DRK-001 موجودی ۱۲۰، FOD-002 موجودی ۸.
 */
class ReservationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private ReservationService $service;
    private ApiClient $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(ReservationService::class);
        $this->store = ApiClient::where('name', 'online-store')->firstOrFail();
    }

    private function product(string $sku): Product
    {
        return Product::where('sku', $sku)->firstOrFail();
    }

    private function reserve(array $items, string $key = 'key-1', string $order = 'ORD-1'): StockReservation
    {
        return $this->service->reserve($this->store, $order, $items, $key);
    }

    private function assertFails(string $code, callable $action): void
    {
        try {
            $action();
            $this->fail("باید خطای {$code} رخ می‌داد");
        } catch (StockOperationException $e) {
            $this->assertSame($code, $e->errorCode);
        }
    }

    public function test_reserve_increases_reserved_but_not_physical_stock(): void
    {
        $reservation = $this->reserve([['sku' => 'DRK-001', 'quantity' => 3]]);

        $this->assertTrue($reservation->wasRecentlyCreated);
        $this->assertSame('active', $reservation->status);

        $product = $this->product('DRK-001');
        $this->assertSame(120, $product->physical_stock);
        $this->assertSame(3, $product->reserved_stock);
        $this->assertSame(117, $product->available_stock);

        $movement = StockMovement::where('movement_type', 'reserve')->sole();
        $this->assertSame(0, (int) $movement->on_hand_change);
        $this->assertSame(3, (int) $movement->reserved_change);
        $this->assertSame($reservation->id, $movement->stock_reservation_id);
    }

    public function test_insufficient_stock_is_rejected_with_details(): void
    {
        try {
            $this->reserve([['sku' => 'FOD-002', 'quantity' => 10]]);
            $this->fail('باید خطای موجودی ناکافی رخ می‌داد');
        } catch (StockOperationException $e) {
            $this->assertSame('insufficient_stock', $e->errorCode);
            $this->assertSame([['sku' => 'FOD-002', 'requested' => 10, 'available_stock' => 8]], $e->details);
        }

        $this->assertSame(0, StockReservation::count());
        $this->assertSame(0, $this->product('FOD-002')->reserved_stock);
    }

    public function test_reservation_is_all_or_nothing(): void
    {
        $this->assertFails('insufficient_stock', fn () => $this->reserve([
            ['sku' => 'DRK-001', 'quantity' => 3],    // کافی است
            ['sku' => 'FOD-002', 'quantity' => 10],   // کافی نیست
        ]));

        // کالای اول هم نباید رزرو شده باشد
        $this->assertSame(0, $this->product('DRK-001')->reserved_stock);
        $this->assertSame(0, StockMovement::where('movement_type', 'reserve')->count());
    }

    public function test_reserved_stock_is_not_available_for_another_order(): void
    {
        $this->reserve([['sku' => 'FOD-002', 'quantity' => 6]], 'key-1', 'ORD-1');

        // فقط ۲ عدد قابل فروش مانده
        $this->assertFails('insufficient_stock', fn () => $this->reserve(
            [['sku' => 'FOD-002', 'quantity' => 3]], 'key-2', 'ORD-2'
        ));

        $this->reserve([['sku' => 'FOD-002', 'quantity' => 2]], 'key-3', 'ORD-3');
        $this->assertSame(0, $this->product('FOD-002')->available_stock);
    }

    public function test_same_idempotency_key_returns_same_reservation_without_reserving_twice(): void
    {
        $first = $this->reserve([['sku' => 'DRK-001', 'quantity' => 3]]);
        $second = $this->reserve([['sku' => 'DRK-001', 'quantity' => 3]]);

        $this->assertSame($first->id, $second->id);
        $this->assertFalse($second->wasRecentlyCreated);
        $this->assertSame(1, StockReservation::count());
        $this->assertSame(3, $this->product('DRK-001')->reserved_stock);
    }

    public function test_same_key_with_different_items_is_a_conflict(): void
    {
        $this->reserve([['sku' => 'DRK-001', 'quantity' => 3]]);

        $this->assertFails('idempotency_conflict', fn () => $this->reserve([['sku' => 'DRK-001', 'quantity' => 5]]));
        $this->assertSame(3, $this->product('DRK-001')->reserved_stock);
    }

    public function test_unknown_or_inactive_product_is_rejected(): void
    {
        $this->assertFails('product_not_found', fn () => $this->reserve([['sku' => 'NOPE-1', 'quantity' => 1]]));

        Product::where('sku', 'DRK-001')->update(['is_active' => false]);
        $this->assertFails('product_not_found', fn () => $this->reserve([['sku' => 'DRK-001', 'quantity' => 1]]));
    }

    public function test_product_of_inactive_category_cannot_be_reserved(): void
    {
        $product = $this->product('DRK-001');
        $product->category->update(['is_active' => false]);   // خود کالا فعال است، دسته‌اش نه

        $this->assertFails('product_not_found', fn () => $this->reserve([['sku' => 'DRK-001', 'quantity' => 1]]));
        $this->assertSame(0, $this->product('DRK-001')->reserved_stock);
    }

    public function test_invalid_items_are_rejected(): void
    {
        $this->assertFails('empty_items', fn () => $this->reserve([]));
        $this->assertFails('invalid_quantity', fn () => $this->reserve([['sku' => 'DRK-001', 'quantity' => 0]]));
        $this->assertFails('duplicate_product', fn () => $this->reserve([
            ['sku' => 'DRK-001', 'quantity' => 1],
            ['sku' => 'DRK-001', 'quantity' => 2],
        ]));
    }

    public function test_finalize_decreases_physical_and_reserved_and_creates_issue_document(): void
    {
        $reservation = $this->reserve([['sku' => 'DRK-001', 'quantity' => 3]]);

        $finalized = $this->service->finalize($reservation);

        $this->assertSame('finalized', $finalized->status);
        $this->assertNotNull($finalized->finalized_at);

        $product = $this->product('DRK-001');
        $this->assertSame(117, $product->physical_stock);
        $this->assertSame(0, $product->reserved_stock);

        $document = InventoryTransaction::where('reservation_id', $reservation->id)->sole();
        $this->assertSame('approved', $document->status);
        $this->assertSame('api', $document->source);
        $this->assertSame('online_sale', $document->type->code);
        $this->assertSame(3, $document->items->sole()->quantity);
    }

    public function test_finalize_twice_does_not_decrease_stock_twice(): void
    {
        $reservation = $this->reserve([['sku' => 'DRK-001', 'quantity' => 3]]);

        $this->service->finalize($reservation);
        $again = $this->service->finalize($reservation);

        $this->assertSame('finalized', $again->status);
        $this->assertSame(117, $this->product('DRK-001')->physical_stock);
        $this->assertSame(1, InventoryTransaction::where('reservation_id', $reservation->id)->count());
    }

    public function test_release_frees_reserved_stock(): void
    {
        $reservation = $this->reserve([['sku' => 'FOD-002', 'quantity' => 5]]);

        $released = $this->service->release($reservation);
        $this->service->release($reservation);   // تکرار: اثری ندارد

        $this->assertSame('released', $released->status);
        $product = $this->product('FOD-002');
        $this->assertSame(8, $product->physical_stock);
        $this->assertSame(0, $product->reserved_stock);
        $this->assertSame(1, StockMovement::where('movement_type', 'release')->count());
    }

    public function test_invalid_status_transitions_are_rejected(): void
    {
        $released = $this->reserve([['sku' => 'DRK-001', 'quantity' => 1]], 'key-1', 'ORD-1');
        $this->service->release($released);
        $this->assertFails('invalid_status', fn () => $this->service->finalize($released));

        $finalized = $this->reserve([['sku' => 'DRK-001', 'quantity' => 1]], 'key-2', 'ORD-2');
        $this->service->finalize($finalized);
        $this->assertFails('invalid_status', fn () => $this->service->release($finalized));
    }

    public function test_expired_reservations_are_released_and_cannot_be_finalized(): void
    {
        $old = $this->reserve([['sku' => 'FOD-002', 'quantity' => 5]], 'key-1', 'ORD-1');
        $fresh = $this->reserve([['sku' => 'DRK-001', 'quantity' => 2]], 'key-2', 'ORD-2');
        $fresh->update(['expires_at' => now()->addHour()]);

        $this->travel(31)->minutes();   // رزرو اول (۳۰ دقیقه‌ای) منقضی شده

        $this->assertFails('invalid_status', fn () => $this->service->finalize($old));

        $this->assertSame(1, $this->service->expireOverdue());

        $this->assertSame('expired', $old->fresh()->status);
        $this->assertSame('active', $fresh->fresh()->status);
        $this->assertSame(0, $this->product('FOD-002')->reserved_stock);
        $this->assertSame(2, $this->product('DRK-001')->reserved_stock);
    }

    public function test_stock_always_matches_movement_history(): void
    {
        $a = $this->reserve([['sku' => 'DRK-001', 'quantity' => 4]], 'key-1', 'ORD-1');
        $b = $this->reserve([['sku' => 'DRK-001', 'quantity' => 6]], 'key-2', 'ORD-2');
        $this->service->finalize($a);
        $this->service->release($b);

        $product = $this->product('DRK-001');
        $movements = StockMovement::where('product_id', $product->id);

        $this->assertSame($product->physical_stock, (int) (clone $movements)->sum('on_hand_change'));
        $this->assertSame($product->reserved_stock, (int) (clone $movements)->sum('reserved_change'));
        $this->assertSame(116, $product->physical_stock);
        $this->assertSame(0, $product->reserved_stock);
    }
}