<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockReservation;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReservationService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReservationPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = BaseSeeder::class;

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($q) => $q->where('name', $role))->firstOrFail();
    }

    private function product(string $sku, int $physical = 20): Product
    {
        $category = Category::firstOrCreate(['name' => 'دسته آزمایشی'], ['is_active' => true]);
        $product = Product::create([
            'sku' => $sku, 'name' => "کالای {$sku}", 'price' => 100000, 'category_id' => $category->id,
            'unit_id' => Unit::first()->id, 'min_stock' => 2, 'is_active' => true,
        ]);
        $product->forceFill(['physical_stock' => $physical])->saveQuietly();

        return $product;
    }

    private function reserve(string $order, string $sku, int $quantity = 2, int $minutes = 30): StockReservation
    {
        return app(ReservationService::class)->reserve(ApiClient::firstOrFail(), $order, [['sku' => $sku, 'quantity' => $quantity]], "key-{$order}", $minutes);
    }

    public function test_only_manager_can_see_reservations(): void
    {
        $this->product('TST-001');
        $reservation = $this->reserve('ORD-1', 'TST-001');

        $this->actingAs($this->userWithRole('warehouse_manager'))->get(route('reservations.index'))->assertOk()->assertSee('ORD-1');
        $this->actingAs($this->userWithRole('warehouse_manager'))->get(route('reservations.show', $reservation))->assertOk();

        foreach (['warehouse_operator', 'system_admin'] as $role) {
            $this->actingAs($this->userWithRole($role))->get(route('reservations.index'))->assertForbidden();
            $this->actingAs($this->userWithRole($role))->get(route('reservations.show', $reservation))->assertForbidden();
        }
    }

    public function test_tabs_split_reservations_by_status(): void
    {
        $this->product('TST-001');
        $service = app(ReservationService::class);

        $this->reserve('ORD-ACTIVE', 'TST-001');
        $service->finalize($this->reserve('ORD-PAID', 'TST-001'));
        $service->release($this->reserve('ORD-CANCEL', 'TST-001'));

        $manager = $this->userWithRole('warehouse_manager');

        // پیش‌فرض: فقط رزروهای فعال
        $this->actingAs($manager)->get(route('reservations.index'))
            ->assertSee('ORD-ACTIVE')->assertDontSee('ORD-PAID')->assertDontSee('ORD-CANCEL');

        $this->actingAs($manager)->get(route('reservations.index', ['tab' => 'finalized']))
            ->assertSee('ORD-PAID')->assertDontSee('ORD-ACTIVE');

        $this->actingAs($manager)->get(route('reservations.index', ['tab' => 'released']))
            ->assertSee('ORD-CANCEL')->assertDontSee('ORD-PAID');

        $this->actingAs($manager)->get(route('reservations.index', ['tab' => 'all']))
            ->assertSee('ORD-ACTIVE')->assertSee('ORD-PAID')->assertSee('ORD-CANCEL');
    }

    public function test_search_by_order_or_reservation_number(): void
    {
        $this->product('TST-001');
        $first = $this->reserve('ORD-111', 'TST-001');
        $this->reserve('ORD-222', 'TST-001');

        $manager = $this->userWithRole('warehouse_manager');

        $this->actingAs($manager)->get(route('reservations.index', ['search' => 'ORD-222']))
            ->assertSee('ORD-222')->assertDontSee('ORD-111');

        $this->actingAs($manager)->get(route('reservations.index', ['search' => '#' . $first->id]))
            ->assertSee('ORD-111');
    }

    public function test_active_reservation_shows_minutes_left_and_held_units(): void
    {
        $this->product('TST-001');
        $manager = $this->userWithRole('warehouse_manager');
        $before = $this->actingAs($manager)->get(route('reservations.index'))->viewData('heldUnits');

        $this->reserve('ORD-1', 'TST-001', 3, 30);
        $this->travel(10)->minutes();

        $response = $this->actingAs($manager)->get(route('reservations.index'));
        $response->assertSee(__(':n دقیقه مانده', ['n' => \App\Support\Fa::number(20)]));
        $this->assertSame(3, $response->viewData('heldUnits') - $before);
    }

    public function test_finalized_reservation_links_to_its_issue_document(): void
    {
        $this->product('TST-001');
        $reservation = $this->reserve('ORD-1', 'TST-001');
        app(ReservationService::class)->finalize($reservation);

        $document = $reservation->fresh()->issueDocument;

        $this->actingAs($this->userWithRole('warehouse_manager'))
            ->get(route('reservations.show', $reservation))
            ->assertOk()
            ->assertSee(__('نهایی‌شده'))
            ->assertSee(route('documents.show', $document))
            ->assertSee(__('فروش اینترنتی'));
    }
}