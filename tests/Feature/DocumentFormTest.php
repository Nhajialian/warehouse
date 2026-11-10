<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentFormTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = BaseSeeder::class;

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($q) => $q->where('name', $role))->firstOrFail();
    }

    private function manager(): User
    {
        return $this->userWithRole('warehouse_manager');
    }

    private function operator(): User
    {
        return $this->userWithRole('warehouse_operator');
    }

    private function product(string $sku, int $physical = 10, int $reserved = 0): Product
    {
        $category = Category::firstOrCreate(['name' => 'دسته آزمایشی'], ['is_active' => true]);
        $product = Product::create([
            'sku' => $sku, 'name' => "کالای {$sku}", 'price' => 100000, 'category_id' => $category->id,
            'unit_id' => Unit::first()->id, 'min_stock' => 2, 'is_active' => true,
        ]);
        $product->forceFill(['physical_stock' => $physical, 'reserved_stock' => $reserved])->saveQuietly();

        return $product;
    }

    public function test_receipt_and_issue_forms_open_for_manager_and_operator_only(): void
    {
        $this->product('TST-001');

        foreach (['warehouse_manager', 'warehouse_operator'] as $role) {
            $user = $this->userWithRole($role);
            $this->actingAs($user)->get(route('documents.create', ['type' => 'purchase_receipt']))->assertOk()->assertSee(__('ثبت رسید ورود'));
            $this->actingAs($user)->get(route('documents.create', ['direction' => 'out']))->assertOk()->assertSee(__('ثبت سند خروج'));
        }

        $this->actingAs($this->userWithRole('system_admin'))->get(route('documents.create'))->assertForbidden();
    }

    public function test_product_from_address_is_preselected(): void
    {
        $product = $this->product('TST-001');

        // کالای انتخاب‌شده در داده‌های اولیه جاوااسکریپت صفحه می‌آید
        $this->actingAs($this->manager())
            ->get(route('documents.create', ['type' => 'purchase_receipt', 'product' => 'TST-001']))
            ->assertOk()
            ->assertSee('"product_id":' . $product->id, false);
    }

    public function test_operator_receipt_waits_for_approval(): void
    {
        $product = $this->product('TST-001', 10);

        $this->actingAs($this->operator())
            ->post(route('documents.store'), [
                'type' => 'purchase_receipt', 'counterparty' => 'پخش البرز', 'notes' => 'فاکتور ۸۸۲۱',
                'items' => [['product_id' => $product->id, 'quantity' => '40']],
            ])
            ->assertRedirect(route('documents.index', ['tab' => 'all']))
            ->assertSessionHas('success');

        $document = InventoryTransaction::latest('id')->first();
        $this->assertSame('pending_approval', $document->status);
        $this->assertSame('پخش البرز', $document->counterparty);
        $this->assertNull($document->approved_by);
        $this->assertSame(10, $product->fresh()->physical_stock);   // هنوز تغییر نکرده
    }

    public function test_manager_receipt_is_approved_immediately(): void
    {
        $product = $this->product('TST-001', 10);
        $manager = $this->manager();

        $this->actingAs($manager)->post(route('documents.store'), [
            'type' => 'purchase_receipt',
            'items' => [['product_id' => $product->id, 'quantity' => '40']],
        ])->assertSessionHas('success');

        $document = InventoryTransaction::latest('id')->first();
        $this->assertSame('approved', $document->status);
        $this->assertSame($manager->id, $document->created_by);
        $this->assertSame($manager->id, $document->approved_by);   // ثبت‌کننده و تأییدکننده یکی است
        $this->assertSame(50, $product->fresh()->physical_stock);
        $this->assertSame(1, $product->movements()->where('inventory_transaction_id', $document->id)->count());
    }

    public function test_manager_issue_decreases_stock_and_keeps_counterparty(): void
    {
        $product = $this->product('TST-001', 10);

        $this->actingAs($this->manager())->post(route('documents.store'), [
            'type' => 'transfer_out', 'counterparty' => 'انبار شعبه کرج',
            'items' => [['product_id' => $product->id, 'quantity' => '4']],
        ])->assertSessionHas('success');

        $document = InventoryTransaction::latest('id')->first();
        $this->assertSame('approved', $document->status);
        $this->assertSame('انبار شعبه کرج', $document->counterparty);
        $this->assertSame(6, $product->fresh()->physical_stock);
    }

    public function test_issue_more_than_available_is_rejected_and_nothing_is_created(): void
    {
        $product = $this->product('TST-001', 10, 7);   // قابل فروش = ۳
        $before = InventoryTransaction::count();

        $this->actingAs($this->operator())->post(route('documents.store'), [
            'type' => 'damage',
            'items' => [['product_id' => $product->id, 'quantity' => '5']],
        ])->assertSessionHasErrors('items.0.quantity');

        $this->assertSame($before, InventoryTransaction::count());
        $this->assertSame(10, $product->fresh()->physical_stock);
    }

    public function test_invalid_type_empty_items_and_duplicates_are_rejected(): void
    {
        $product = $this->product('TST-001', 10);
        $manager = $this->manager();

        // فروش اینترنتی فقط از راه API ساخته می‌شود
        $this->actingAs($manager)->post(route('documents.store'), [
            'type' => 'online_sale', 'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('type');

        $this->actingAs($manager)->post(route('documents.store'), ['type' => 'purchase_receipt', 'items' => []])
            ->assertSessionHasErrors('items');

        $this->actingAs($manager)->post(route('documents.store'), [
            'type' => 'purchase_receipt',
            'items' => [['product_id' => $product->id, 'quantity' => 1], ['product_id' => $product->id, 'quantity' => 2]],
        ])->assertSessionHasErrors('items.1.product_id');

        $this->actingAs($manager)->post(route('documents.store'), [
            'type' => 'purchase_receipt', 'items' => [['product_id' => $product->id, 'quantity' => 0]],
        ])->assertSessionHasErrors('items.0.quantity');
    }
}