<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CountPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = BaseSeeder::class;

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($q) => $q->where('name', $role))->firstOrFail();
    }

    private function category(): Category
    {
        return Category::firstOrCreate(['name' => 'دسته شمارش'], ['is_active' => true]);
    }

    private function product(string $sku, int $physical, int $reserved = 0, bool $active = true): Product
    {
        $product = Product::create([
            'sku' => $sku, 'name' => "کالای {$sku}", 'price' => 100000, 'category_id' => $this->category()->id,
            'unit_id' => Unit::first()->id, 'min_stock' => 2, 'is_active' => $active,
        ]);
        $product->forceFill(['physical_stock' => $physical, 'reserved_stock' => $reserved])->saveQuietly();

        return $product;
    }

    public function test_count_page_shows_active_products_of_category(): void
    {
        $this->product('CNT-001', 10);
        $this->product('CNT-OFF', 0, 0, false);   // غیرفعال و بدون موجودی: نمایش داده نمی‌شود
        $this->product('CNT-LEFT', 5, 0, false);  // غیرفعال ولی در قفسه موجود: قابل شمارش

        foreach (['warehouse_manager', 'warehouse_operator'] as $role) {
            $this->actingAs($this->userWithRole($role))
                ->get(route('counts.create', ['category' => $this->category()->id]))
                ->assertOk()
                ->assertSee('CNT-001')
                ->assertSee('CNT-LEFT')
                ->assertDontSee('CNT-OFF');
        }

        $this->actingAs($this->userWithRole('system_admin'))->get(route('counts.create'))->assertForbidden();
    }

    public function test_manager_count_creates_both_adjustments_and_fixes_stock_immediately(): void
    {
        $short = $this->product('CNT-001', 10);
        $over = $this->product('CNT-002', 5);
        $same = $this->product('CNT-003', 7);
        $notCounted = $this->product('CNT-004', 9);
        $before = InventoryTransaction::count();

        $this->actingAs($this->userWithRole('warehouse_manager'))->post(route('counts.store'), [
            'category_id' => $this->category()->id,
            'initial_stock' => json_encode([$short->id => $short->physical_stock, $over->id => $over->physical_stock, $same->id => $same->physical_stock, $notCounted->id => $notCounted->physical_stock]),
            'counts' => [$short->id => '8', $over->id => '۶', $same->id => '7', $notCounted->id => ''],
        ])->assertRedirect(route('documents.index', ['tab' => 'all']))->assertSessionHas('success');

        $this->assertSame($before + 2, InventoryTransaction::count());
        $this->assertSame(8, $short->fresh()->physical_stock);
        $this->assertSame(6, $over->fresh()->physical_stock);      // ارقام فارسی هم پذیرفته شد
        $this->assertSame(7, $same->fresh()->physical_stock);
        $this->assertSame(9, $notCounted->fresh()->physical_stock);

        $codes = InventoryTransaction::latest('id')->take(2)->get()->map(fn ($d) => [$d->type->code, $d->status])->all();
        $this->assertEqualsCanonicalizing([['adjustment_decrease', 'approved'], ['adjustment_increase', 'approved']], $codes);
    }

    public function test_operator_count_waits_for_manager_approval(): void
    {
        $product = $this->product('CNT-001', 10);

        $this->actingAs($this->userWithRole('warehouse_operator'))->post(route('counts.store'), [
            'category_id' => $this->category()->id,
            'initial_stock' => json_encode([$product->id => $product->physical_stock]),
            'counts' => [$product->id => '7'],
        ])->assertSessionHas('success');

        $document = InventoryTransaction::latest('id')->first();
        $this->assertSame('adjustment_decrease', $document->type->code);
        $this->assertSame('pending_approval', $document->status);
        $this->assertSame(3, $document->items->first()->quantity);
        $this->assertSame(10, $product->fresh()->physical_stock);   // هنوز تغییر نکرده
    }

    public function test_equal_count_creates_no_document(): void
    {
        $product = $this->product('CNT-001', 10);
        $before = InventoryTransaction::count();

        $this->actingAs($this->userWithRole('warehouse_manager'))->post(route('counts.store'), [
            'category_id' => $this->category()->id,
            'initial_stock' => json_encode([$product->id => $product->physical_stock]),
            'counts' => [$product->id => '10'],
        ])->assertRedirect(route('counts.create', ['category' => $this->category()->id]))->assertSessionHas('success');

        $this->assertSame($before, InventoryTransaction::count());
    }

    public function test_count_below_reserved_or_empty_is_rejected(): void
    {
        $product = $this->product('CNT-001', 10, 4);
        $manager = $this->userWithRole('warehouse_manager');
        $before = InventoryTransaction::count();

        $this->actingAs($manager)->post(route('counts.store'), [
            'category_id' => $this->category()->id,
            'initial_stock' => json_encode([$product->id => $product->physical_stock]),
            'counts' => [$product->id => '3'],
        ])->assertSessionHasErrors("counts.{$product->id}");

        $this->actingAs($manager)->post(route('counts.store'), [
            'category_id' => $this->category()->id,
            'initial_stock' => json_encode([$product->id => $product->physical_stock]),
            'counts' => [$product->id => ''],
        ])->assertSessionHasErrors('counts');

        $this->actingAs($manager)->post(route('counts.store'), [
            'category_id' => $this->category()->id,
            'initial_stock' => json_encode([$product->id => $product->physical_stock]),
            'counts' => [$product->id => '-2'],
        ])->assertSessionHasErrors("counts.{$product->id}");

        $this->assertSame($before, InventoryTransaction::count());
        $this->assertSame(10, $product->fresh()->physical_stock);
    }

    public function test_second_adjustment_is_blocked_while_one_is_pending(): void
    {
        $product = $this->product('CNT-001', 10);
        $operator = $this->userWithRole('warehouse_operator');
        $data = [
            'category_id' => $this->category()->id,
            'initial_stock' => json_encode([$product->id => $product->physical_stock]),
            'counts' => [$product->id => '7'],
        ];

        $this->actingAs($operator)->post(route('counts.store'), $data)->assertSessionHas('success');
        $before = InventoryTransaction::count();

        $this->actingAs($operator)->post(route('counts.store'), $data)
            ->assertSessionHasErrors("counts.{$product->id}");

        $this->assertSame($before, InventoryTransaction::count());
    }

    public function test_count_is_rejected_when_product_category_changes(): void
    {
        $product = $this->product('CNT-101', 180);
        $other = $this->product('CNT-102', 200);

        $originalCategory = $this->category();
        $newCategory = Category::create([
            'name' => 'دسته جدید آزمایشی',
            'is_active' => true,
        ]);

        // تغییر دسته کالا در حین شمارش
        $product->update(['category_id' => $newCategory->id]);
        $before = InventoryTransaction::count();

        $this->actingAs($this->userWithRole('warehouse_manager'))
            ->from(route('counts.create'))
            ->post(route('counts.store'), [
                'category_id' => $originalCategory->id,
                'initial_stock' => json_encode([$product->id => $product->physical_stock, $other->id => $other->physical_stock]),
                'counts' => [$product->id => '170', $other->id => '210'],
            ])
            ->assertRedirect(route('counts.create'))
            ->assertSessionHasErrors('counts')
            ->assertSessionMissing('success');

        $this->assertSame($before, InventoryTransaction::count());
        $this->assertSame(180, $product->fresh()->physical_stock);
        $this->assertSame(200, $other->fresh()->physical_stock);
    }

    public function test_an_intervening_sale_rejects_the_whole_stale_count(): void
    {
        $sold = $this->product('CNT-SOLD', 10);
        $other = $this->product('CNT-OTHER', 5);
        $manager = $this->userWithRole('warehouse_manager');
        $initial = json_encode([$sold->id => 10, $other->id => 5]);
        $this->actingAs($manager)->get(route('counts.create', ['category' => $this->category()->id]))
            ->assertOk()->assertSee('name="initial_stock"', false);
        app(StockService::class)->createDocument(
            'offline_sale', [['product_id' => $sold->id, 'quantity' => 2]], $manager, approveNow: true
        );
        $before = InventoryTransaction::count();
        $this->from(route('counts.create'))->post(route('counts.store'), [
            'category_id' => $this->category()->id,
            'initial_stock' => $initial,
            'counts' => [$sold->id => '10', $other->id => '4'],
        ])->assertSessionHasErrors('counts')->assertSessionMissing('success')->assertSessionMissing('_old_input.counts');
        $this->assertSame($before, InventoryTransaction::count());
        $this->assertSame(8, $sold->fresh()->physical_stock);
        $this->assertSame(5, $other->fresh()->physical_stock);
    }

    public function test_count_from_old_form_without_initial_stock_requires_refresh(): void
    {
        $product = $this->product('CNT-OLD', 8);
        $this->actingAs($this->userWithRole('warehouse_manager'))->post(route('counts.store'), [
            'category_id' => $this->category()->id,
            'counts' => [$product->id => '10'],
        ])->assertSessionHasErrors('counts');
        $this->assertSame(8, $product->fresh()->physical_stock);
    }
}
