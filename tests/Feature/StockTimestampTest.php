<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\ReservationService;
use App\Services\StockAlertService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StockTimestampTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        // زمان برنامه را از ساعت واقعی دیتابیس جدا می‌کنیم تا بازنویسی خودکار پنهان نماند.
        $this->travelTo(now()->subDay()->startOfSecond());
    }

    private function reserve(): StockReservation
    {
        return app(ReservationService::class)->reserve(
            ApiClient::where('name', 'online-store')->firstOrFail(),
            'ORDER-TIME',
            [['sku' => 'DRK-001', 'quantity' => 2]],
            'reservation-time'
        )->refresh();
    }

    public function test_release_preserves_the_original_deadline(): void
    {
        $reservation = $this->reserve();
        $deadline = $reservation->expires_at;
        $this->assertTrue($deadline->equalTo(now()->addMinutes(30)));

        $this->travel(10)->minutes();
        app(ReservationService::class)->release($reservation);
        $reservation->refresh();

        $this->assertSame('released', $reservation->status);
        $this->assertTrue($reservation->released_at->equalTo(now()));
        $this->assertEquals($deadline, $reservation->expires_at);
    }

    public function test_finalize_preserves_the_original_deadline(): void
    {
        $reservation = $this->reserve();
        $deadline = $reservation->expires_at;

        $this->travel(5)->minutes();
        app(ReservationService::class)->finalize($reservation);
        $reservation->refresh();

        $this->assertSame('finalized', $reservation->status);
        $this->assertTrue($reservation->finalized_at->equalTo(now()));
        $this->assertEquals($deadline, $reservation->expires_at);
    }

    public function test_late_expiry_keeps_the_deadline_and_records_the_actual_release_time(): void
    {
        $reservation = $this->reserve();
        $deadline = $reservation->expires_at;
        $service = app(ReservationService::class);

        $this->travel(29)->minutes();
        $this->assertSame(0, $service->expireOverdue());
        $this->assertSame('active', $reservation->refresh()->status);

        $this->travel(2)->minutes();
        $this->assertSame(1, $service->expireOverdue());
        $reservation->refresh();

        $this->assertSame('expired', $reservation->status);
        $this->assertTrue($reservation->released_at->equalTo(now()));
        $this->assertEquals($deadline, $reservation->expires_at);
        $this->assertSame(0, $service->expireOverdue());
    }

    public function test_resolving_an_alert_preserves_the_time_of_the_last_shortage(): void
    {
        $product = Product::where('sku', 'FOD-002')->firstOrFail();
        $shortage = [['sku' => $product->sku, 'requested' => 20, 'available_stock' => 8]];
        $alerts = app(StockAlertService::class);
        $alerts->lostDemand($shortage);

        $this->travel(3)->minutes();
        $alerts->lostDemand($shortage);
        $alert = StockAlert::open()->where('product_id', $product->id)
            ->where('type', StockAlert::LOST_DEMAND)->sole();
        $lastSeen = $alert->last_seen_at;
        $this->assertTrue($lastSeen->equalTo(now()));

        $this->travel(7)->minutes();
        app(StockService::class)->createDocument(
            'purchase_receipt',
            [['product_id' => $product->id, 'quantity' => 20]],
            User::where('email', 'manager@warehouse.test')->firstOrFail(),
            approveNow: true
        );
        $alert->refresh();

        $this->assertSame('resolved', $alert->status);
        $this->assertTrue($alert->resolved_at->equalTo(now()));
        $this->assertEquals($lastSeen, $alert->last_seen_at);
    }
}
