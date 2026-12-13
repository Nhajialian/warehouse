<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = BaseSeeder::class;

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($q) => $q->where('name', $role))->firstOrFail();
    }

    // کالای آزمایشی با موجودی دلخواه
    private function product(string $sku, int $physical, int $reserved = 0, int $min = 5, bool $active = true, int $discount = 0): Product
    {
        $category = Category::firstOrCreate(['name' => 'دسته آزمایشی'], ['is_active' => true]);

        $product = Product::create([
            'sku' => $sku, 'name' => "کالای {$sku}", 'brand' => 'برند آزمایشی', 'price' => 200000,
            'discount_percent' => $discount, 'category_id' => $category->id, 'unit_id' => Unit::first()->id,
            'min_stock' => $min, 'is_active' => $active,
        ]);
        $product->forceFill(['physical_stock' => $physical, 'reserved_stock' => $reserved])->saveQuietly();

        return $product;
    }

    public function test_manager_and_operator_can_see_products_but_admin_cannot(): void
    {
        $this->product('TST-001', 50);

        $this->actingAs($this->userWithRole('warehouse_manager'))->get(route('products.index'))->assertOk()->assertSee('TST-001');
        $this->actingAs($this->userWithRole('warehouse_operator'))->get(route('products.index'))->assertOk()->assertSee('TST-001');
        $this->actingAs($this->userWithRole('system_admin'))->get(route('products.index'))->assertForbidden();
    }

    public function test_search_finds_by_name_or_sku(): void
    {
        $this->product('TST-001', 50);
        $this->product('TST-002', 50);

        $this->actingAs($this->userWithRole('warehouse_manager'))
            ->get(route('products.index', ['search' => 'TST-002']))
            ->assertOk()
            ->assertSee('TST-002')
            ->assertDontSee('TST-001');
    }

    public function test_status_tabs_filter_products(): void
    {
        $this->product('TST-OK', 50, 0, 5);                 // موجود
        $this->product('TST-LOW', 10, 7, 5);                // قابل فروش ۳ ← کم‌موجودی
        $this->product('TST-OUT', 4, 4, 5);                 // قابل فروش ۰ ← ناموجود
        $this->product('TST-OFF', 50, 0, 5, false);         // غیرفعال
        $manager = $this->userWithRole('warehouse_manager');

        $this->actingAs($manager)->get(route('products.index', ['tab' => 'low']))
            ->assertSee('TST-LOW')->assertDontSee('TST-OK')->assertDontSee('TST-OUT')->assertDontSee('TST-OFF');

        $this->actingAs($manager)->get(route('products.index', ['tab' => 'out']))
            ->assertSee('TST-OUT')->assertDontSee('TST-LOW')->assertDontSee('TST-OFF');

        $this->actingAs($manager)->get(route('products.index', ['tab' => 'inactive']))
            ->assertSee('TST-OFF')->assertDontSee('TST-OK');

        // زبانه «همه» کالای غیرفعال را نشان نمی‌دهد
        $this->actingAs($manager)->get(route('products.index'))
            ->assertSee('TST-OK')->assertDontSee('TST-OFF');
    }

    public function test_category_filter(): void
    {
        $this->product('TST-001', 50);
        $other = Category::create(['name' => 'دسته دیگر', 'is_active' => true]);
        $this->product('TST-002', 50)->update(['category_id' => $other->id]);

        $this->actingAs($this->userWithRole('warehouse_operator'))
            ->get(route('products.index', ['category' => $other->id]))
            ->assertSee('TST-002')
            ->assertDontSee('TST-001');
    }

    public function test_list_shows_discounted_final_price(): void
    {
        $this->product('TST-001', 50, 0, 5, true, 10);   // ۲۰۰٬۰۰۰ با ۱۰٪ تخفیف = ۱۸۰٬۰۰۰

        $this->actingAs($this->userWithRole('warehouse_manager'))
            ->get(route('products.index'))
            ->assertSee('۱۸۰٬۰۰۰');
    }

    public function test_show_page_has_stock_images_and_specifications(): void
    {
        $product = $this->product('TST-001', 30, 4);
        $product->images()->create(['path' => 'products/TST-001.jpg', 'sort_order' => 1]);
        $product->specifications()->create(['name' => 'حجم', 'value' => '۷۵۰ میلی‌لیتر', 'sort_order' => 1]);

        $this->actingAs($this->userWithRole('warehouse_operator'))
            ->get(route('products.show', $product))
            ->assertOk()
            ->assertSee($product->name)
            ->assertSee('۲۶')                          // قابل فروش = ۳۰ − ۴
            ->assertSee('products/TST-001.jpg', false)
            ->assertSee('۷۵۰ میلی‌لیتر');
    }

    public function test_admin_cannot_open_product_details(): void
    {
        $product = $this->product('TST-001', 30);

        $this->actingAs($this->userWithRole('system_admin'))
            ->get(route('products.show', $product))
            ->assertForbidden();
    }
}