<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Category;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\TransactionType;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserToken;
use App\Services\ReservationService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentApprovalModeTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $operator;
    private User $manager;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = User::factory()->withRole('warehouse_operator')->create();
        $this->manager = User::factory()->withRole('warehouse_manager')->create();
        $this->product = Product::create([
            'sku' => 'AUD-101', 'name' => 'نمونه آزمایشی', 'price' => 100000,
            'category_id' => Category::create(['name' => 'گروه آزمایشی تأیید', 'is_active' => true])->id,
            'unit_id' => Unit::firstOrFail()->id, 'min_stock' => 1, 'is_active' => true,
        ]);
        $this->product->forceFill(['physical_stock' => 20])->saveQuietly();
    }

    private function items(): array
    {
        return [['product_id' => $this->product->id, 'quantity' => 2]];
    }

    public function test_automatic_sale_is_not_displayed_as_an_operator_approval_after_policy_changes(): void
    {
        $doc = app(StockService::class)->createDocument('offline_sale', $this->items(), $this->operator);
        TransactionType::where('code', 'offline_sale')->update(['requires_approval' => true]);
        $this->assertSame('automatic', $doc->refresh()->approval_mode);
        $this->assertSame($this->operator->id, $doc->created_by);
        $this->assertSame($this->operator->id, $doc->approved_by);
        $this->assertSame(18, $this->product->refresh()->physical_stock);
        $this->assertSame($this->operator->id, StockMovement::where('inventory_transaction_id', $doc->id)->sole()->user_id);
        $this->actingAs($this->operator)->get(route('documents.show', $doc))
            ->assertOk()->assertSee('روش تأیید')->assertSee('تأیید خودکار')
            ->assertDontSee('تأییدکننده')->assertDontSee('تأیید دستی مدیر');
    }

    public function test_app_cannot_choose_mode_and_explicit_manager_approval_is_manual(): void
    {
        $operator = UserToken::issue($this->operator, 'test')[0];
        $manager = UserToken::issue($this->manager, 'test')[0];
        $id = $this->withToken($operator)->postJson('/api/v1/app/documents', [
            'type' => 'purchase_receipt', 'approval_mode' => 'automatic',
            'items' => [['sku' => $this->product->sku, 'quantity' => 2]],
        ])->assertCreated()->assertJsonPath('data.status', 'pending_approval')
            ->assertJsonStructure(['data' => ['approval_mode']])->assertJsonPath('data.approval_mode', null)->json('data.id');
        $url = '/api/v1/app/documents/'.$id;
        $this->withToken($operator)->postJson($url.'/approve')->assertForbidden();
        $this->assertSame(20, $this->product->refresh()->physical_stock);
        TransactionType::where('code', 'purchase_receipt')->update(['requires_approval' => false]);
        $this->withToken($manager)->postJson($url.'/approve', ['approval_mode' => 'automatic'])
            ->assertOk()->assertJsonPath('data.approval_mode', 'manual')
            ->assertJsonPath('data.approved_by', $this->manager->name);
        $this->withToken($operator)->getJson($url)->assertOk()->assertJsonPath('data.approval_mode', 'manual');
        $this->withToken($operator)->getJson('/api/v1/app/documents')->assertOk()->assertJsonPath('data.0.approval_mode', 'manual');
        $this->assertSame(22, $this->product->refresh()->physical_stock);
        $this->actingAs($this->manager)->get(route('documents.show', $id))->assertOk()
            ->assertSee('تأیید دستی مدیر')->assertSee('تأییدکننده')->assertSee($this->manager->name);
    }

    public function test_immediate_manager_submission_and_operator_auto_receipt_use_the_same_mode(): void
    {
        foreach ([$this->manager, $this->operator] as $user) {
            if ($user->is($this->operator)) {
                TransactionType::where('code', 'purchase_receipt')->update(['requires_approval' => false]);
            }
            $this->withToken(UserToken::issue($user, 'test')[0])->postJson('/api/v1/app/documents', [
                'type' => 'purchase_receipt', 'approval_mode' => 'manual',
                'items' => [['sku' => $this->product->sku, 'quantity' => 2]],
            ])->assertCreated()->assertJsonPath('data.status', 'approved')
                ->assertJsonPath('data.approval_mode', 'automatic')->assertJsonPath('data.created_by', $user->name);
        }
        $this->assertSame(24, $this->product->refresh()->physical_stock);
    }

    public function test_rejected_receipt_has_a_reviewer_but_no_approval_mode(): void
    {
        $stock = app(StockService::class);
        $doc = $stock->createDocument('purchase_receipt', $this->items(), $this->operator);
        $stock->reject($doc, $this->manager, 'خطای ثبت');
        $this->assertNull($doc->refresh()->approval_mode);
        $this->assertSame('rejected', $doc->status);
        $this->actingAs($this->operator)->get(route('documents.show', $doc))->assertOk()
            ->assertSee('ردکننده')->assertSee($this->manager->name)->assertDontSee('روش تأیید');
        $this->assertSame(20, $this->product->refresh()->physical_stock);
    }

    public function test_missing_legacy_mode_is_not_guessed_from_equal_account_ids(): void
    {
        $doc = app(StockService::class)->createDocument('offline_sale', $this->items(), $this->operator);
        $doc->update(['approval_mode' => null]);
        $this->actingAs($this->operator)->get(route('documents.show', $doc))
            ->assertOk()->assertSee('روش تأیید')->assertSee('ثبت نشده')->assertSee('حساب ثبت‌شده برای تأیید')
            ->assertDontSee('تأیید خودکار')->assertDontSee('تأیید دستی مدیر');
    }

    public function test_online_sale_is_automatic_and_replaying_finalize_does_not_duplicate_it(): void
    {
        $service = app(ReservationService::class);
        $reservation = $service->reserve(ApiClient::where('name', 'online-store')->sole(), 'TEST-1', [
            ['sku' => $this->product->sku, 'quantity' => 2],
        ], 'approval-mode-1');
        $service->finalize($reservation);
        $service->finalize($reservation);
        $doc = InventoryTransaction::where('reservation_id', $reservation->id)->sole();
        $this->assertSame('api', $doc->source);
        $this->assertSame('automatic', $doc->approval_mode);
        $this->assertSame(18, $this->product->refresh()->physical_stock);
        $this->assertSame(0, $this->product->reserved_stock);
    }
}
