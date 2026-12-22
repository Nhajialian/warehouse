<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserToken;
use App\Services\StockService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductSkuTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = BaseSeeder::class;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->withRole('warehouse_manager')->create();
    }

    private function product(string $sku): Product
    {
        $category = Category::firstOrCreate(['name' => 'دسته آزمایشی'], ['is_active' => true]);

        return Product::create([
            'sku' => $sku, 'name' => 'کالای آزمایشی', 'price' => 100000,
            'category_id' => $category->id, 'unit_id' => Unit::first()->id, 'min_stock' => 2, 'is_active' => true,
        ]);
    }

    private function receive(string $sku): Product
    {
        $product = $this->product($sku);
        app(StockService::class)->createDocument('purchase_receipt', [
            ['product_id' => $product->id, 'quantity' => 7],
        ], $this->manager, approveNow: true);

        return $product;
    }

    public static function validCodes(): array
    {
        return [
            'zero' => ['0'],
            'length-50' => [str_repeat('A', 50)],
            'length-51' => [str_repeat('A', 51)],
            'length-64' => [str_repeat('A', 64)],
        ];
    }

    #[DataProvider('validCodes')]
    public function test_app_filters_movements_by_exact_sku(string $sku): void
    {
        $this->receive($sku);
        $this->receive('OTHER-1');

        $this->withToken(UserToken::issue($this->manager)[0])
            ->getJson('/api/v1/app/movements?product='.$sku)
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.product.sku', $sku);
    }

    public function test_app_preserves_empty_unknown_and_too_long_sku_rules(): void
    {
        $this->receive('OTHER-1');
        $this->withToken(UserToken::issue($this->manager)[0]);
        $total = StockMovement::count();
        $this->getJson('/api/v1/app/movements')->assertOk()->assertJsonPath('meta.total', $total);
        $this->getJson('/api/v1/app/movements?product=')->assertOk()->assertJsonPath('meta.total', $total);
        foreach (['0', 'UNKNOWN'] as $missing) {
            $this->getJson('/api/v1/app/movements?product='.$missing)
                ->assertOk()->assertJsonPath('meta.total', 0)->assertJsonCount(0, 'data');
        }
        $this->getJson('/api/v1/app/movements?product='.str_repeat('A', 65))->assertUnprocessable();
    }

    public function test_app_can_receive_zero_sku(): void
    {
        $product = $this->product('0');

        $this->withToken(UserToken::issue($this->manager)[0])->postJson('/api/v1/app/documents', [
            'type' => 'purchase_receipt', 'items' => [['sku' => '0', 'quantity' => 7]],
        ])->assertCreated();
        $this->assertSame(7, $product->fresh()->physical_stock);
    }

    public function test_panel_filters_movements_by_zero_sku(): void
    {
        $product = $this->receive('0');
        $this->receive('OTHER-1');

        $this->actingAs($this->manager)->get(route('movements.index', ['product' => '0']))
            ->assertOk()->assertViewHas('movements', fn ($page) => $page->total() === 1
                && $page->first()->product_id === $product->id);
    }

    public function test_panel_unknown_sku_does_not_show_unrelated_movements(): void
    {
        $this->receive('OTHER-1');

        $this->actingAs($this->manager)->get(route('movements.index', ['product' => 'UNKNOWN']))
            ->assertOk()->assertViewHas('movements', fn ($page) => $page->total() === 0)
            ->assertViewHas('filtered', true);
        $this->get(route('movements.index'))
            ->assertOk()->assertViewHas('movements', fn ($page) => $page->total() === StockMovement::count());
    }

    public function test_panel_presets_zero_sku_in_document_form(): void
    {
        $product = $this->product('0');

        $this->actingAs($this->manager)->get(route('documents.create', ['direction' => 'in', 'product' => '0']))
            ->assertOk()->assertViewHas('lines', fn ($rows) => ($rows[0]['product_id'] ?? null) === $product->id);
    }
}
