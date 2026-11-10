<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReservationService;
use App\Services\StockService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = BaseSeeder::class;

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($q) => $q->where('name', $role))->firstOrFail();
    }

    // کالای آزمایشی با موجودی فیزیکی، رزرو و حداقل دلخواه (مستقیم، بدون سند)
    private function product(string $sku, int $physical, int $reserved = 0, int $min = 5, bool $active = true): Product
    {
        $category = Category::firstOrCreate(['name' => 'دسته آزمایشی'], ['is_active' => true]);
        $product = Product::create([
            'sku' => $sku, 'name' => "کالای {$sku}", 'price' => 100000, 'category_id' => $category->id,
            'unit_id' => Unit::first()->id, 'min_stock' => $min, 'is_active' => $active,
        ]);
        $product->forceFill(['physical_stock' => $physical, 'reserved_stock' => $reserved])->saveQuietly();

        return $product;
    }

    // ورود کالا با سند تأییدشده، تا گردش واقعی ثبت شود
    private function receive(Product $product, int $quantity, ?User $by = null): void
    {
        $by ??= $this->userWithRole('warehouse_manager');
        app(StockService::class)->createDocument('purchase_receipt', [['product_id' => $product->id, 'quantity' => $quantity]], $by, approveNow: true);
    }

    // ---------------- موجودی انبار ----------------

    public function test_manager_and_operator_see_stock_but_admin_cannot(): void
    {
        $this->product('TST-001', 10);

        foreach (['warehouse_manager', 'warehouse_operator'] as $role) {
            $this->actingAs($this->userWithRole($role))->get(route('stock.index'))->assertOk()->assertSee('TST-001');
        }

        $this->actingAs($this->userWithRole('system_admin'))->get(route('stock.index'))->assertForbidden();
    }

    public function test_most_urgent_product_comes_first_and_inactive_is_hidden(): void
    {
        $this->product('TST-OK', 100, 0, 5);          // خیلی بیشتر از حداقل
        $this->product('TST-LOW', 6, 3, 5);           // قابل فروش ۳ ≤ حداقل ۵
        $this->product('TST-OUT', 4, 4, 5);           // قابل فروش صفر
        $this->product('TST-OFF', 0, 0, 5, false);    // غیرفعال

        // جستجوی «TST-» تا کالاهای نمونه احتمالی دیتابیس آزمایشی در نتیجه نیایند
        $this->actingAs($this->userWithRole('warehouse_manager'))
            ->get(route('stock.index', ['search' => 'TST-']))
            ->assertOk()
            ->assertSeeInOrder(['TST-OUT', 'TST-LOW', 'TST-OK'])
            ->assertDontSee('TST-OFF');
    }

    public function test_tabs_and_stats_use_available_stock(): void
    {
        $manager = $this->userWithRole('warehouse_manager');
        $stats = fn () => $this->actingAs($manager)->get(route('stock.index'))->viewData('stats');
        $before = $stats();   // ممکن است کالای نمونه از قبل در دیتابیس آزمایشی باشد

        $this->product('TST-OK', 100, 0, 5);
        $this->product('TST-LOW', 6, 3, 5);
        $this->product('TST-OUT', 4, 4, 5);

        $this->actingAs($manager)->get(route('stock.index', ['tab' => 'low', 'search' => 'TST-']))
            ->assertSee('TST-LOW')->assertDontSee('TST-OK')->assertDontSee('TST-OUT');

        $this->actingAs($manager)->get(route('stock.index', ['tab' => 'out', 'search' => 'TST-']))
            ->assertSee('TST-OUT')->assertDontSee('TST-LOW');

        $after = $stats();
        $this->assertSame(3, $after['products'] - $before['products']);
        $this->assertSame(110, $after['physical'] - $before['physical']);
        $this->assertSame(7, $after['reserved'] - $before['reserved']);
        $this->assertSame(2, $after['needsReceipt'] - $before['needsReceipt']);   // LOW و OUT
    }

    // ---------------- گردش موجودی ----------------

    public function test_movements_page_shows_document_and_reservation_rows(): void
    {
        $product = $this->product('TST-001', 0, 0, 2);
        $this->receive($product, 20);

        $store = ApiClient::firstOrFail();
        app(ReservationService::class)->reserve($store, 'ORD-77', [['sku' => 'TST-001', 'quantity' => 3]], 'key-77');

        $this->actingAs($this->userWithRole('warehouse_operator'))
            ->get(route('movements.index'))
            ->assertOk()
            ->assertSee(__('ورود کالا'))
            ->assertSee(__('رزرو سفارش'))
            ->assertSee('ORD-77')
            ->assertSee($store->name);

        $this->actingAs($this->userWithRole('system_admin'))->get(route('movements.index'))->assertForbidden();
    }

    public function test_filters_by_product_kind_source_and_search(): void
    {
        $manager = $this->userWithRole('warehouse_manager');
        $count = fn (array $query) => $this->actingAs($manager)->get(route('movements.index', $query))->viewData('movements')->total();

        // تعداد قبل از ساخت داده؛ چون ممکن است گردش نمونه از قبل در دیتابیس آزمایشی باشد
        $queries = [
            'all' => [], 'kindDamage' => ['kind' => 'damage'], 'kindReceipt' => ['kind' => 'receipt'],
            'api' => ['source' => 'api'], 'user' => ['source' => 'user'], 'today' => ['period' => 'today'],
        ];
        $before = array_map($count, $queries);

        $a = $this->product('TST-A', 0, 0, 2);
        $b = $this->product('TST-B', 0, 0, 2);

        $this->receive($a, 10);
        $this->receive($b, 10);
        app(StockService::class)->createDocument('damage', [['product_id' => $a->id, 'quantity' => 2]], $manager, approveNow: true);
        app(ReservationService::class)->reserve(ApiClient::firstOrFail(), 'ORD-9', [['sku' => 'TST-B', 'quantity' => 1]], 'key-9');

        $added = fn (string $key) => $count($queries[$key]) - $before[$key];

        $this->assertSame(4, $added('all'));
        $this->assertSame(1, $added('kindDamage'));
        $this->assertSame(2, $added('kindReceipt'));
        $this->assertSame(1, $added('api'));                                // فقط رزرو
        $this->assertSame(3, $added('user'));
        $this->assertSame(4, $added('today'));
        $this->assertSame(2, $count(['product' => 'TST-A']));               // ورود + ضایعات
        $this->assertSame(1, $count(['search' => 'ORD-9']));
        $this->assertSame(2, $count(['search' => 'TST-B']));
    }

    public function test_expired_reservation_is_labeled_and_filtered(): void
    {
        $this->product('TST-001', 10, 0, 2);
        app(ReservationService::class)->reserve(ApiClient::firstOrFail(), 'ORD-1', [['sku' => 'TST-001', 'quantity' => 2]], 'key-1', 30);

        $this->travel(31)->minutes();
        app(ReservationService::class)->expireOverdue();

        $manager = $this->userWithRole('warehouse_manager');

        $this->actingAs($manager)->get(route('movements.index', ['kind' => 'expire']))
            ->assertSee(__('انقضای رزرو'))
            ->assertSee(__('زمان‌بندی خودکار'));

        $this->assertSame(0, $this->actingAs($manager)->get(route('movements.index', ['kind' => 'release', 'search' => 'ORD-1']))->viewData('movements')->total());
    }

    public function test_operator_sees_document_number_but_link_only_for_own_documents(): void
    {
        $product = $this->product('TST-001', 0, 0, 2);
        $this->receive($product, 5);   // سند مدیر

        $document = \App\Models\InventoryTransaction::latest('id')->first();

        $this->actingAs($this->userWithRole('warehouse_operator'))
            ->get(route('movements.index'))
            ->assertSee($document->document_number)
            ->assertDontSee(route('documents.show', $document));

        $this->actingAs($this->userWithRole('warehouse_manager'))
            ->get(route('movements.index'))
            ->assertSee(route('documents.show', $document));
    }
}