<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\TransactionType;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSetupTest extends TestCase
{
    use RefreshDatabase;      // قبل از هر تست، دیتابیس تست را از نو می‌سازد

    protected $seed = true;   // Seederها را هم اجرا می‌کند

    public function test_three_roles_are_seeded(): void
    {
        $names = Role::pluck('name')->sort()->values()->all();

        $this->assertSame(['system_admin', 'warehouse_manager', 'warehouse_operator'], $names);
    }

    public function test_transaction_types_are_seeded(): void
    {
                $this->assertSame(8, TransactionType::count());
        $this->assertTrue((bool) TransactionType::where('code', 'transfer_out')->value('requires_approval'));
        $this->assertSame('out', TransactionType::where('code', 'online_sale')->value('direction'));
    }

    public function test_user_factory_creates_user_with_role(): void
    {
        $user = User::factory()->withRole('warehouse_manager')->create();

        $this->assertSame('warehouse_manager', $user->role->name);
    }

    public function test_sample_products_and_store_client_are_seeded(): void
    {
        $this->assertSame(3, Category::count());
        $this->assertSame(8, Product::count());

        $store = ApiClient::where('name', 'online-store')->firstOrFail();
        $this->assertSame(64, strlen($store->token_hash));   // فقط هش SHA-256 ذخیره شده
    }

    // موجودی هر کالا باید دقیقاً برابر جمع گردش‌های آن کالا باشد
    public function test_every_stock_unit_has_movement_history(): void
    {
        $this->assertGreaterThan(0, (int) Product::sum('physical_stock'));

        foreach (Product::all() as $product) {
            $this->assertSame(
                $product->physical_stock,
                (int) StockMovement::where('product_id', $product->id)->sum('on_hand_change'),
                "موجودی کالای {$product->sku} با گردش آن نمی‌خواند"
            );
        }
    }

    // رزرو بیشتر از موجودی فیزیکی باید توسط خود دیتابیس رد شود
    public function test_reserved_stock_cannot_exceed_physical_stock(): void
    {
        $category = Category::create(['name' => 'دسته آزمایشی']);
        $unit = Unit::firstOrFail();

        $this->expectException(QueryException::class);

        // forceCreate چون موجودی عمداً در fillable نیست
        Product::forceCreate([
            'sku' => 'TEST-001',
            'name' => 'کالای آزمایشی',
            'price' => 1000,
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'physical_stock' => 5,
            'reserved_stock' => 10,
        ]);
    }
}