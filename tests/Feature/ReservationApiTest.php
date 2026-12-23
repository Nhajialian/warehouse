<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Product;
use App\Models\StockReservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * تست endpointهای رزرو و استعلام موجودی، همان‌طور که فروشگاه صدایشان می‌زند.
 * داده نمونه: DRK-001 موجودی ۱۲۰، FOD-002 موجودی ۸.
 */
class ReservationApiTest extends TestCase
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

    private function api(?string $key = null)
    {
        $request = $this->withToken($this->token)->withHeader('Accept', 'application/json');

        return $key ? $request->withHeader('Idempotency-Key', $key) : $request;
    }

    private function reserve(array $items, string $key = 'key-1', string $order = 'ORD-1')
    {
        return $this->api($key)->postJson('/api/v1/reservations', ['order_id' => $order, 'items' => $items]);
    }

    public function test_store_can_reserve_stock(): void
    {
        $response = $this->reserve([['sku' => 'DRK-001', 'quantity' => 3]]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.order_id', 'ORD-1')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.items.0.sku', 'DRK-001')
            ->assertJsonPath('data.items.0.quantity', 3)
            ->assertJsonStructure(['data' => ['reservation_id', 'expires_at', 'document_number']]);

        $this->assertSame(3, Product::where('sku', 'DRK-001')->value('reserved_stock'));
    }

    public function test_missing_idempotency_key_is_rejected(): void
    {
        $this->api()->postJson('/api/v1/reservations', [
            'order_id' => 'ORD-1',
            'items' => [['sku' => 'DRK-001', 'quantity' => 1]],
        ])->assertStatus(422)->assertJsonPath('error.code', 'validation_error');
    }

    public function test_invalid_body_is_rejected(): void
    {
        $this->reserve([['sku' => 'DRK-001', 'quantity' => 0]])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error');

        $this->api('key-2')->postJson('/api/v1/reservations', [
            'order_id' => 'ORD 1 !',   // کاراکتر غیرمجاز
            'items' => [['sku' => 'DRK-001', 'quantity' => 1]],
        ])->assertStatus(422);
    }

    public function test_insufficient_stock_returns_409_with_details(): void
    {
        $this->reserve([['sku' => 'FOD-002', 'quantity' => 10]])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'insufficient_stock')
            ->assertJsonPath('error.details.0.sku', 'FOD-002')
            ->assertJsonPath('error.details.0.available_stock', 8);
    }

    public function test_repeating_the_same_request_returns_the_same_reservation(): void
    {
        $first = $this->reserve([['sku' => 'DRK-001', 'quantity' => 3]])->assertStatus(201);
        $second = $this->reserve([['sku' => 'DRK-001', 'quantity' => 3]])->assertStatus(200);

        $this->assertSame($first->json('data.reservation_id'), $second->json('data.reservation_id'));
        $this->assertSame(3, Product::where('sku', 'DRK-001')->value('reserved_stock'));
    }

    public function test_same_key_with_different_order_is_a_conflict(): void
    {
        $this->reserve([['sku' => 'DRK-001', 'quantity' => 3]]);

        $this->reserve([['sku' => 'DRK-001', 'quantity' => 3]], 'key-1', 'ORD-OTHER')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'idempotency_conflict');
    }

    public function test_store_can_see_reservation_status(): void
    {
        $id = $this->reserve([['sku' => 'DRK-001', 'quantity' => 2]])->json('data.reservation_id');

        $this->api()->getJson("/api/v1/reservations/{$id}")
            ->assertOk()
            ->assertJsonPath('data.reservation_id', $id)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_store_cannot_see_another_stores_reservation(): void
    {
        $id = $this->reserve([['sku' => 'DRK-001', 'quantity' => 2]])->json('data.reservation_id');

        // یک فروشگاه دیگر با توکن خودش
        $otherToken = 'another-store-token-000000000000000000000000000000000000000000';
        ApiClient::create(['name' => 'other-store', 'token_hash' => hash('sha256', $otherToken), 'is_active' => true]);

        $this->withToken($otherToken)->getJson("/api/v1/reservations/{$id}")
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'not_found');

        $this->withToken($otherToken)->postJson("/api/v1/reservations/{$id}/finalize")
            ->assertStatus(404);
    }

    public function test_finalize_after_payment(): void
    {
        $id = $this->reserve([['sku' => 'DRK-001', 'quantity' => 3]])->json('data.reservation_id');

        $response = $this->api()->postJson("/api/v1/reservations/{$id}/finalize");

        $response->assertOk()->assertJsonPath('data.status', 'finalized');
        $this->assertStringStartsWith('WH-', $response->json('data.document_number'));

        // تکرار: همان جواب، بدون کم شدن دوباره
        $this->api()->postJson("/api/v1/reservations/{$id}/finalize")->assertOk();
        $this->assertSame(117, Product::where('sku', 'DRK-001')->value('physical_stock'));
    }

    public function test_release_after_cancel(): void
    {
        $id = $this->reserve([['sku' => 'FOD-002', 'quantity' => 5]])->json('data.reservation_id');

        $this->api()->postJson("/api/v1/reservations/{$id}/release")
            ->assertOk()
            ->assertJsonPath('data.status', 'released');

        $this->assertSame(0, Product::where('sku', 'FOD-002')->value('reserved_stock'));
    }

    public function test_finalized_reservation_cannot_be_released(): void
    {
        $id = $this->reserve([['sku' => 'DRK-001', 'quantity' => 1]])->json('data.reservation_id');
        $this->api()->postJson("/api/v1/reservations/{$id}/finalize");

        $this->api()->postJson("/api/v1/reservations/{$id}/release")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'invalid_status');
    }

    public function test_unknown_reservation_returns_404(): void
    {
        $this->api()->getJson('/api/v1/reservations/99999')->assertStatus(404);
    }

    public function test_stock_check(): void
    {
        $this->api()->postJson('/api/v1/stock/check', ['items' => [
            ['sku' => 'DRK-001', 'quantity' => 3],
            ['sku' => 'FOD-002', 'quantity' => 10],
            ['sku' => 'NOPE-1', 'quantity' => 1],
        ]])
            ->assertOk()
            ->assertJsonPath('data.0.is_available', true)
            ->assertJsonPath('data.0.available_stock', 120)
            ->assertJsonPath('data.1.is_available', false)
            ->assertJsonPath('data.1.available_stock', 8)
            ->assertJsonPath('data.2.available_stock', 0);

        // استعلام چیزی رزرو نمی‌کند
        $this->assertSame(0, StockReservation::count());
    }

    public function test_stock_check_treats_inactive_category_as_unavailable(): void
    {
        Product::where('sku', 'DRK-001')->firstOrFail()->category->update(['is_active' => false]);

        $this->api()->postJson('/api/v1/stock/check', ['items' => [['sku' => 'DRK-001', 'quantity' => 1]]])
            ->assertOk()
            ->assertJsonPath('data.0.available_stock', 0)
            ->assertJsonPath('data.0.is_available', false);
    }

    public function test_persian_text_is_readable_in_json(): void
    {
        $content = $this->api()->getJson('/api/v1/products/DRK-001')->getContent();

        $this->assertStringContainsString('آب معدنی', $content);
        $this->assertStringNotContainsString('\u06', $content);
    }

    public function test_expire_command_releases_overdue_reservations(): void
    {
        $id = $this->reserve([['sku' => 'FOD-002', 'quantity' => 5]])->json('data.reservation_id');

        $this->travel(31)->minutes();
        $this->artisan('reservations:expire')->assertSuccessful();

        $this->assertSame('expired', StockReservation::find($id)->status);
        $this->assertSame(0, Product::where('sku', 'FOD-002')->value('reserved_stock'));
    }

    public function test_stock_check_rejects_repeated_skus_in_one_basket_only(): void
    {
        $row = ['sku' => 'FOD-002', 'quantity' => 5];
        $before = StockReservation::count();
        foreach ([1, 2] as $attempt) {
            $this->api()->postJson('/api/v1/stock/check', ['items' => [$row]])
                ->assertOk()->assertJsonPath('data.0.is_available', true);
        }
        $this->api()->postJson('/api/v1/stock/check', ['items' => [$row, $row]])
            ->assertStatus(409)->assertJsonPath('error.code', 'duplicate_product');
        $this->api()->postJson('/api/v1/stock/check', ['items' => [['sku' => 'FOD-002', 'quantity' => 10]]])
            ->assertOk()->assertJsonPath('data.0.is_available', false);
        $this->assertSame($before, StockReservation::count());
        $this->assertSame(0, Product::where('sku', 'FOD-002')->value('reserved_stock'));
    }

    public function test_new_key_cannot_reserve_an_active_order_again_even_with_different_items(): void
    {
        $items = [['sku' => 'FOD-002', 'quantity' => 2]];
        $before = StockReservation::count();
        $id = $this->reserve($items)->assertCreated()->json('data.reservation_id');
        $this->reserve($items, 'new-key')->assertStatus(409)->assertJsonPath('error.code', 'duplicate_order');
        $this->reserve([['sku' => 'DRK-001', 'quantity' => 1]], 'another-key')
            ->assertStatus(409)->assertJsonPath('error.code', 'duplicate_order');
        $this->reserve($items)->assertOk()->assertJsonPath('data.reservation_id', $id);
        $this->assertSame($before + 1, StockReservation::count());
        $this->assertSame(2, Product::where('sku', 'FOD-002')->value('reserved_stock'));
        $this->assertSame(0, Product::where('sku', 'DRK-001')->value('reserved_stock'));
    }

    public function test_finalized_order_blocks_new_keys_but_original_key_replays(): void
    {
        $items = [['sku' => 'FOD-002', 'quantity' => 2]];
        $id = $this->reserve($items)->assertCreated()->json('data.reservation_id');
        $this->api()->postJson("/api/v1/reservations/{$id}/finalize")->assertOk();
        $this->reserve($items, 'new-key')->assertStatus(409)->assertJsonPath('error.code', 'duplicate_order');
        $this->reserve($items)->assertOk()->assertJsonPath('data.status', 'finalized');
        $this->assertSame(6, Product::where('sku', 'FOD-002')->value('physical_stock'));
        $this->assertSame(0, Product::where('sku', 'FOD-002')->value('reserved_stock'));
    }

    public function test_released_and_expired_orders_can_be_retried_with_a_new_key(): void
    {
        $items = [['sku' => 'FOD-002', 'quantity' => 2]];
        $id = $this->reserve($items)->assertCreated()->json('data.reservation_id');
        $this->api()->postJson("/api/v1/reservations/{$id}/release")->assertOk();
        $this->reserve($items)->assertOk()->assertJsonPath('data.status', 'released');
        $this->reserve($items, 'key-2')->assertCreated();
        $this->travel(31)->minutes();
        $this->artisan('reservations:expire')->assertSuccessful();
        $this->reserve($items, 'key-2')->assertOk()->assertJsonPath('data.status', 'expired');
        $this->reserve($items, 'key-3')->assertCreated();
        $this->assertSame(2, Product::where('sku', 'FOD-002')->value('reserved_stock'));
    }

    public function test_order_number_and_key_are_scoped_to_the_store(): void
    {
        $items = [['sku' => 'FOD-002', 'quantity' => 2]];
        $first = $this->reserve($items)->assertCreated()->json('data.reservation_id');
        $this->token = str_repeat('b', 64);
        ApiClient::create(['name' => 'second-store', 'token_hash' => hash('sha256', $this->token), 'is_active' => true]);
        $second = $this->reserve($items)->assertCreated()->json('data.reservation_id');
        $this->assertNotSame($first, $second);
        $this->assertSame(4, Product::where('sku', 'FOD-002')->value('reserved_stock'));
    }
}