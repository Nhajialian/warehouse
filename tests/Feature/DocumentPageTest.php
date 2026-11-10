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

class DocumentPageTest extends TestCase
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

    // کالای آزمایشی با موجودی فیزیکی دلخواه
    private function product(int $physical = 10): Product
    {
        $category = Category::firstOrCreate(['name' => 'دسته آزمایشی'], ['is_active' => true]);
        $product = Product::create([
            'sku' => 'TST-' . fake()->unique()->numberBetween(100, 999), 'name' => 'کالای آزمایشی', 'price' => 100000,
            'category_id' => $category->id, 'unit_id' => Unit::first()->id, 'min_stock' => 2, 'is_active' => true,
        ]);
        $product->forceFill(['physical_stock' => $physical])->saveQuietly();

        return $product;
    }

    // سند در انتظار تأیید که اپراتور ثبت کرده
    private function pendingDocument(string $type, Product $product, int $quantity, ?User $by = null): InventoryTransaction
    {
        return app(StockService::class)->createDocument($type, [['product_id' => $product->id, 'quantity' => $quantity]], $by ?? $this->operator());
    }

    public function test_manager_sees_pending_documents_and_admin_cannot_open(): void
    {
        $document = $this->pendingDocument('purchase_receipt', $this->product(), 5);

        $this->actingAs($this->manager())->get(route('documents.index'))
            ->assertOk()->assertSee($document->document_number)->assertSee(__('تأیید'));

        $this->actingAs($this->userWithRole('system_admin'))->get(route('documents.index'))->assertForbidden();
    }

    public function test_operator_sees_only_own_documents(): void
    {
        $product = $this->product();
        $own = $this->pendingDocument('purchase_receipt', $product, 5);
        $other = $this->pendingDocument('purchase_receipt', $product, 3, $this->manager());
        app(StockService::class)->reject($other, $this->manager(), 'آزمایشی');   // سند دیگری که مال اپراتور نیست

        $this->actingAs($this->operator())->get(route('documents.index'))
            ->assertOk()->assertSee($own->document_number)->assertDontSee($other->document_number);

        $this->actingAs($this->operator())->get(route('documents.show', $own))->assertOk();
        $this->actingAs($this->operator())->get(route('documents.show', $other))->assertForbidden();
    }

    public function test_operator_cannot_approve_or_reject(): void
    {
        $document = $this->pendingDocument('purchase_receipt', $this->product(), 5);

        $this->actingAs($this->operator())->post(route('documents.approve', $document))->assertForbidden();
        $this->actingAs($this->operator())->post(route('documents.reject', $document), ['reason' => 'x'])->assertForbidden();
        $this->assertSame('pending_approval', $document->fresh()->status);
    }

    public function test_manager_approves_receipt_and_stock_increases(): void
    {
        $product = $this->product(10);
        $document = $this->pendingDocument('purchase_receipt', $product, 5);

        $this->actingAs($this->manager())
            ->from(route('documents.index'))
            ->post(route('documents.approve', $document))
            ->assertRedirect(route('documents.index'))
            ->assertSessionHas('success');

        $this->assertSame('approved', $document->fresh()->status);
        $this->assertSame(15, $product->fresh()->physical_stock);

        // بعد از تأیید، صفحه سند موجودی بعد از سند را نشان می‌دهد
        $this->actingAs($this->manager())->get(route('documents.show', $document))->assertOk()->assertSee('۱۵');
    }

    public function test_approving_issue_with_insufficient_stock_shows_error_and_changes_nothing(): void
    {
        $product = $this->product(10);
        $document = $this->pendingDocument('damage', $product, 8);
        $product->forceFill(['physical_stock' => 3])->saveQuietly();   // موجودی بین ثبت و تأیید کم شد

        $this->actingAs($this->manager())
            ->post(route('documents.approve', $document))
            ->assertSessionHas('error');

        $this->assertSame('pending_approval', $document->fresh()->status);
        $this->assertSame(3, $product->fresh()->physical_stock);
    }

    public function test_reject_needs_reason_and_keeps_stock(): void
    {
        $product = $this->product(10);
        $document = $this->pendingDocument('purchase_receipt', $product, 5);
        $manager = $this->manager();

        $this->actingAs($manager)->post(route('documents.reject', $document), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame('pending_approval', $document->fresh()->status);

        $this->actingAs($manager)->post(route('documents.reject', $document), ['reason' => 'تعداد با فاکتور نمی‌خواند'])
            ->assertSessionHas('success');

        $fresh = $document->fresh();
        $this->assertSame('rejected', $fresh->status);
        $this->assertStringContainsString('تعداد با فاکتور نمی‌خواند', $fresh->notes);
        $this->assertSame(10, $product->fresh()->physical_stock);
    }

    public function test_document_cannot_be_approved_twice(): void
    {
        $product = $this->product(10);
        $document = $this->pendingDocument('purchase_receipt', $product, 5);
        $manager = $this->manager();

        $this->actingAs($manager)->post(route('documents.approve', $document));
        $this->actingAs($manager)->post(route('documents.approve', $document))->assertSessionHas('error');

        $this->assertSame(15, $product->fresh()->physical_stock);   // فقط یک بار اضافه شده
    }

    public function test_tabs_filter_by_status(): void
    {
        $product = $this->product(10);
        $pending = $this->pendingDocument('purchase_receipt', $product, 1);
        $approved = $this->pendingDocument('purchase_receipt', $product, 2);
        app(StockService::class)->approve($approved, $this->manager());

        $this->actingAs($this->manager())->get(route('documents.index', ['tab' => 'approved']))
            ->assertSee($approved->document_number)->assertDontSee($pending->document_number);
    }
}