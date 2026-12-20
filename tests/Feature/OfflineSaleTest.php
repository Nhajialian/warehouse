<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\TransactionType;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserToken;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfflineSaleTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = BaseSeeder::class;

    private function operator(): User
    {
        return User::factory()->withRole('warehouse_operator')->create();
    }

    private function product(): Product
    {
        $product = Product::create([
            'sku' => 'SALE-001',
            'name' => 'شامپوی آزمایشی',
            'category_id' => Category::create(['name' => 'گروه فروش آزمایشی', 'is_active' => true])->id,
            'unit_id' => Unit::firstOrFail()->id,
            'price' => 100000,
            'min_stock' => 2,
            'is_active' => true,
        ]);
        $product->forceFill(['physical_stock' => 50, 'reserved_stock' => 30])->saveQuietly();

        return $product;
    }

    public function test_operator_sale_is_final_and_leaves_reservations_intact(): void
    {
        $operator = $this->operator();
        $product = $this->product();
        $this->actingAs($operator)->post(route('documents.store'), [
            'type' => 'offline_sale',
            'items' => [['product_id' => $product->id, 'quantity' => '20']],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $sale = InventoryTransaction::where('created_by', $operator->id)->sole();
        $this->assertSame('approved', $sale->status);
        $this->assertSame($operator->id, $sale->approved_by);
        $this->assertNotNull($sale->approved_at);
        $this->assertSame(30, $product->refresh()->physical_stock);
        $this->assertSame(30, $product->reserved_stock);
        $this->assertSame(0, $product->available_stock);
        $movement = $product->movements()->where('inventory_transaction_id', $sale->id)->sole();
        $this->assertSame(-20, (int) $movement->on_hand_change);
        $this->assertSame(0, (int) $movement->reserved_change);
    }

    public function test_sale_cannot_consume_reserved_stock(): void
    {
        $product = $this->product();
        $before = InventoryTransaction::count();
        $this->actingAs($this->operator())->post(route('documents.store'), [
            'type' => 'offline_sale',
            'items' => [['product_id' => $product->id, 'quantity' => 25]],
        ])->assertSessionHasErrors('items.0.quantity');

        $this->assertSame($before, InventoryTransaction::count());
        $this->assertSame(50, $product->refresh()->physical_stock);
        $this->assertSame(30, $product->reserved_stock);
        $this->assertSame(0, $product->movements()->count());
    }

    public function test_other_operator_documents_still_wait_for_manager(): void
    {
        $operator = $this->operator();
        $product = $this->product();
        foreach (['purchase_receipt', 'damage', 'internal_use', 'transfer_out'] as $type) {
            $this->actingAs($operator)->post(route('documents.store'), [
                'type' => $type, 'items' => [['product_id' => $product->id, 'quantity' => 3]],
            ])->assertSessionHasNoErrors()->assertSessionHas('success');
            $doc = InventoryTransaction::latest('id')->firstOrFail();
            $this->assertSame($type, $doc->type->code);
            $this->assertSame('pending_approval', $doc->status);
            $this->assertNull($doc->approved_by);
        }
        $this->assertSame(50, $product->refresh()->physical_stock);
        $this->assertSame(0, $product->movements()->count());
    }

    public function test_app_reports_policy_and_finalizes_operator_sale(): void
    {
        $product = $this->product();
        $token = UserToken::issue($this->operator(), 'test')[0];
        $this->withToken($token)->getJson('/api/v1/app/document-types')->assertOk()
            ->assertJsonFragment(['code' => 'offline_sale', 'requires_approval' => false]);

        $this->withToken($token)->postJson('/api/v1/app/documents', [
            'type' => 'offline_sale', 'items' => [['sku' => $product->sku, 'quantity' => 7]],
        ])->assertStatus(201)->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.type.code', 'offline_sale');

        $this->assertSame(43, $product->refresh()->physical_stock);
        $this->assertSame(30, $product->reserved_stock);
        $this->assertSame(13, $product->available_stock);
    }

    public function test_operator_form_distinguishes_sale_and_damage(): void
    {
        $this->actingAs($this->operator())->get(route('documents.create', ['direction' => 'out']))
            ->assertOk()->assertSee('نوع خروج را انتخاب کنید')
            ->assertSee('value="offline_sale" data-immediate="1"', false)
            ->assertSee('value="damage" data-immediate="0"', false);
    }

    public function test_migration_only_changes_policy_not_existing_pending_documents(): void
    {
        $migration = require database_path('migrations/2026_12_20_100000_auto_approve_offline_sales.php');
        $migration->down();
        $product = $this->product();
        $operator = $this->operator();
        $this->actingAs($operator)->post(route('documents.store'), [
            'type' => 'offline_sale', 'items' => [['product_id' => $product->id, 'quantity' => 3]],
        ])->assertSessionHas('success');
        $doc = InventoryTransaction::where('created_by', $operator->id)->sole();
        $this->assertSame('pending_approval', $doc->status);

        $migration->up();
        $this->assertFalse(TransactionType::where('code', 'offline_sale')->firstOrFail()->requires_approval);
        $this->assertTrue(TransactionType::where('code', 'damage')->firstOrFail()->requires_approval);
        $this->assertSame('pending_approval', $doc->refresh()->status);
        $this->assertSame(50, $product->refresh()->physical_stock);
        $this->assertSame(0, $product->movements()->count());
    }
}
