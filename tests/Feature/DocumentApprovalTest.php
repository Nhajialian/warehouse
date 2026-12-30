<?php

namespace Tests\Feature;

use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\TransactionType;
use App\Models\User;
use App\Models\UserToken;
use Database\Seeders\CategorySeeder;
use Database\Seeders\InitialStockSeeder;
use Database\Seeders\ProductSeeder;
use Database\Seeders\TransactionTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $manager;
    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        // در اجرای گزینشی، ممکن است کلاس قبلی فقط اطلاعات پایه را ساخته باشد.
        if (! Product::where('sku', 'DRK-001')->exists()) {
            $this->seed([CategorySeeder::class, ProductSeeder::class, InitialStockSeeder::class]);
        }
        $this->manager = User::where('email', 'manager@warehouse.test')->firstOrFail();
        $this->operator = User::where('email', 'operator@warehouse.test')->firstOrFail();
    }

    private function form(array $enabled): array
    {
        $page = $this->actingAs($this->manager)->get(route('documents.approval.edit'))->assertOk();

        return [
            'snapshot' => $page->viewData('snapshot'),
            'automatic' => $page->viewData('types')->mapWithKeys(fn ($type) => [
                $type->code => in_array($type->code, $enabled, true) ? '1' : '0',
            ])->all(),
        ];
    }

    private function savePolicy(array $enabled): void
    {
        $data = $this->form($enabled);
        $this->put(route('documents.approval.update'), $data)->assertSessionHasNoErrors()
            ->assertRedirect(route('documents.approval.edit'))->assertSessionHas('success');
    }

    private function record(Product $product, string $code, int $qty = 1): InventoryTransaction
    {
        $this->actingAs($this->operator)->post(route('documents.store'), [
            'type' => $code, 'items' => [['product_id' => $product->id, 'quantity' => $qty]],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        return InventoryTransaction::where('created_by', $this->operator->id)->latest('id')->firstOrFail();
    }

    public function test_only_warehouse_manager_can_view_or_update_the_seven_types(): void
    {
        $this->get(route('documents.approval.edit'))->assertRedirect(route('login'));
        $this->actingAs($this->manager)->get(route('documents.index'))->assertSee('تنظیمات تأیید');
        $form = $this->form([]);
        $this->assertEqualsCanonicalizing([
            'purchase_receipt', 'offline_sale', 'transfer_out', 'internal_use', 'damage',
            'adjustment_increase', 'adjustment_decrease',
        ], array_keys($form['automatic']));

        foreach ([$this->operator, User::factory()->withRole('system_admin')->create()] as $other) {
            $this->actingAs($other)->get(route('documents.approval.edit'))->assertForbidden();
            $this->put(route('documents.approval.update'), $form)->assertForbidden();
        }
        $this->actingAs($this->operator)->get(route('documents.index'))->assertDontSee('تنظیمات تأیید');
        $this->assertDatabaseHas('transaction_types', ['code' => 'offline_sale', 'requires_approval' => false]);
    }

    public function test_receipt_toggle_is_prospective_and_prior_documents_can_still_be_approved_once(): void
    {
        $item = Product::where('sku', 'DRK-001')->firstOrFail();
        $base = $item->physical_stock;
        $pending = $this->record($item, 'purchase_receipt', 3);
        $this->savePolicy(['purchase_receipt']);
        $this->assertSame('pending_approval', $pending->refresh()->status);
        $this->assertSame($base, $item->refresh()->physical_stock);
        $applied = $this->record($item, 'purchase_receipt', 4);
        $this->assertSame('approved', $applied->status);
        $this->assertSame($base + 4, $item->refresh()->physical_stock);
        $this->savePolicy([]);
        $this->assertSame('approved', $applied->refresh()->status);
        $this->actingAs($this->operator)->get(route('documents.show', $applied))
            ->assertOk()->assertSee('در تأیید خودکار، سامانه نام ثبت‌کننده');
        $this->assertSame('pending_approval', $this->record($item, 'purchase_receipt', 2)->status);
        $this->assertSame($base + 4, $item->refresh()->physical_stock);
        $this->actingAs($this->manager)->post(route('documents.approve', $pending))->assertSessionHas('success');
        $this->post(route('documents.approve', $pending))->assertSessionHas('error');
        $this->assertSame($base + 7, $item->refresh()->physical_stock);
        $this->assertSame(1, $item->movements()->where('inventory_transaction_id', $pending->id)->count());
    }

    public function test_sales_can_wait_without_reserving_and_manager_documents_still_apply(): void
    {
        $item = Product::where('sku', 'DRK-001')->firstOrFail();
        $this->savePolicy([]);
        $before = [$item->physical_stock, $item->reserved_stock];
        $sale = $this->record($item, 'offline_sale', 2);
        $this->assertSame('pending_approval', $sale->status);
        $this->assertStringContainsString('تحویل ندهید', session('success'));
        $this->assertSame($before, [$item->refresh()->physical_stock, $item->reserved_stock]);
        $this->assertDatabaseMissing('stock_movements', ['inventory_transaction_id' => $sale->id]);
        $this->actingAs($this->manager)->post(route('documents.store'), [
            'type' => 'offline_sale', 'items' => [['product_id' => $item->id, 'quantity' => 3]],
        ])->assertSessionHas('success');
        $this->assertSame($before[0] - 3, $item->refresh()->physical_stock);
        $this->assertSame('pending_approval', $sale->refresh()->status);
    }

    public function test_operator_issue_types_are_independent_and_protect_reserved_stock(): void
    {
        $item = Product::where('sku', 'DRK-001')->firstOrFail();
        $item->forceFill(['physical_stock' => 10, 'reserved_stock' => 7])->saveQuietly();
        $this->savePolicy(['internal_use', 'damage', 'transfer_out']);
        foreach (['internal_use', 'damage', 'transfer_out'] as $type) {
            $this->assertSame('approved', $this->record($item, $type)->status);
        }
        $before = InventoryTransaction::count();
        $this->post(route('documents.store'), [
            'type' => 'damage', 'items' => [['product_id' => $item->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('items.0.quantity');
        $this->assertSame($before, InventoryTransaction::count());
        $this->assertSame(7, $item->refresh()->physical_stock);
        $this->assertSame(7, $item->reserved_stock);
    }

    public function test_app_reads_current_rules_and_cannot_override_them_on_submit(): void
    {
        $item = Product::where('sku', 'DRK-001')->firstOrFail();
        $before = $item->physical_stock;
        $token = UserToken::issue($this->operator, 'test')[0];
        $this->withToken($token)->getJson('/api/v1/app/document-types')->assertOk()
            ->assertJsonFragment(['code' => 'offline_sale', 'requires_approval' => false]);
        $this->savePolicy(['purchase_receipt']);
        $this->withToken($token)->getJson('/api/v1/app/document-types')->assertOk()
            ->assertJsonFragment(['code' => 'offline_sale', 'requires_approval' => true])
            ->assertJsonFragment(['code' => 'purchase_receipt', 'requires_approval' => false]);
        $lines = [['sku' => $item->sku, 'quantity' => 2]];
        $this->withToken($token)->postJson('/api/v1/app/documents', [
            'type' => 'offline_sale', 'items' => $lines, 'approveNow' => true, 'requires_approval' => false,
        ])->assertCreated()->assertJsonPath('data.status', 'pending_approval');
        $this->assertSame($before, $item->refresh()->physical_stock);
        $this->withToken($token)->postJson('/api/v1/app/documents', [
            'type' => 'purchase_receipt', 'items' => $lines,
        ])->assertCreated()->assertJsonPath('data.status', 'approved');
        $this->assertSame($before + 2, $item->refresh()->physical_stock);
    }

    public function test_mixed_count_applies_only_the_enabled_direction_and_reports_both_outcomes(): void
    {
        $more = Product::where('sku', 'DRK-001')->firstOrFail();
        $less = Product::where('category_id', $more->category_id)->where('id', '!=', $more->id)->firstOrFail();
        $initial = [$more->id => $more->physical_stock, $less->id => $less->physical_stock];
        $this->savePolicy(['adjustment_increase']);
        $this->actingAs($this->operator)->post(route('counts.store'), [
            'category_id' => $more->category_id, 'initial_stock' => json_encode($initial),
            'counts' => [$more->id => $initial[$more->id] + 1, $less->id => $initial[$less->id] - 1],
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($msg) =>
            str_contains($msg, 'در انتظار تأیید') && str_contains($msg, 'اعمال شد'));
        $this->assertSame($initial[$more->id] + 1, $more->refresh()->physical_stock);
        $this->assertSame($initial[$less->id], $less->refresh()->physical_stock);
        $this->savePolicy(['adjustment_decrease']);
        $this->actingAs($this->operator)->post(route('counts.store'), [
            'category_id' => $more->category_id, 'initial_stock' => json_encode($initial),
            'counts' => [$less->id => $initial[$less->id] - 2],
        ])->assertSessionHasErrors('counts.'.$less->id);
        $this->assertSame($initial[$less->id], $less->refresh()->physical_stock);
        $this->post(route('counts.store'), [
            'category_id' => $more->category_id, 'initial_stock' => json_encode([$more->id => $more->physical_stock]),
            'counts' => [$more->id => $more->physical_stock - 1],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame($initial[$more->id], $more->refresh()->physical_stock);
    }

    public function test_partial_invalid_and_online_sale_inputs_cannot_change_any_policy(): void
    {
        $data = $this->form(['purchase_receipt']);
        $before = TransactionType::pluck('requires_approval', 'code')->all();
        foreach (['online_sale', 'unknown', 'invalid', 'missing', 'empty'] as $case) {
            $form = $data;
            if ($case === 'missing') {
                unset($form['automatic']['damage']);
            } elseif ($case === 'empty') {
                unset($form['automatic']);
            } elseif ($case === 'invalid') {
                $form['automatic']['damage'] = 'yes';
            } else {
                $form['automatic'][$case] = '0';
            }
            $this->put(route('documents.approval.update'), $form)->assertSessionHasErrors();
            $this->assertSame($before, TransactionType::pluck('requires_approval', 'code')->all());
        }
    }

    public function test_stale_settings_do_not_overwrite_newer_changes(): void
    {
        $old = $this->form(['damage']);
        $this->savePolicy(['purchase_receipt']);
        $this->put(route('documents.approval.update'), $old)->assertSessionHasErrors('automatic');
        $this->assertDatabaseHas('transaction_types', ['code' => 'purchase_receipt', 'requires_approval' => false]);
        $this->assertDatabaseHas('transaction_types', ['code' => 'damage', 'requires_approval' => true]);
    }

    public function test_running_seeders_again_preserves_manager_choices(): void
    {
        $this->savePolicy(['purchase_receipt']);
        $this->seed(TransactionTypeSeeder::class);
        $this->assertDatabaseHas('transaction_types', ['code' => 'purchase_receipt', 'requires_approval' => false]);
        $this->assertDatabaseHas('transaction_types', ['code' => 'offline_sale', 'requires_approval' => true]);
        $this->assertDatabaseHas('transaction_types', ['code' => 'online_sale', 'requires_approval' => false]);
        $initial = InventoryTransaction::where('notes', 'ثبت موجودی اولیه (داده نمونه)')->sole();
        $initial->update(['notes' => 'ورود قبلی']);
        $this->seed(InitialStockSeeder::class);
        $this->seed(InitialStockSeeder::class);
        $this->assertSame(240, Product::where('sku', 'DRK-001')->value('physical_stock'));
    }
}
