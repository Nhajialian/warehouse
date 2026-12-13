<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * تست فیلدهای جدید کالا در API و مسیر دسته‌بندی‌ها.
 */
class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private string $token = 'test-token-for-online-store-0000000000000000000000000000000000';

    protected function setUp(): void
    {
        parent::setUp();

        ApiClient::create([
            'name' => 'test-store',
            'token_hash' => hash('sha256', $this->token),
            'is_active' => true,
        ]);
    }

    private function api()
    {
        return $this->withToken($this->token)->withHeader('Accept', 'application/json');
    }

    public function test_product_includes_brand_images_and_attributes(): void
    {
        $product = Product::where('sku', 'DRK-001')->first();
        $product->update(['brand' => 'دماوند', 'short_description' => 'آب معدنی طبیعی']);
        $product->images()->create(['path' => 'products/drk-001-2.jpg', 'sort_order' => 2]);
        $product->images()->create(['path' => 'products/drk-001-1.jpg', 'sort_order' => 1]);
        $product->specifications()->create(['name' => 'حجم', 'value' => '۱.۵ لیتر']);

        $response = $this->api()->getJson('/api/v1/products/DRK-001')->assertOk();

        $response->assertJsonPath('data.brand', 'دماوند')
            ->assertJsonPath('data.short_description', 'آب معدنی طبیعی')
            ->assertJsonPath('data.category.is_active', true)
            ->assertJsonPath('data.attributes.0.name', 'حجم')
            ->assertJsonPath('data.attributes.0.value', '۱.۵ لیتر')
            ->assertJsonCount(2, 'data.images');

        // تصویر اصلی = اولین تصویر به ترتیب نمایش
        $this->assertStringEndsWith('/storage/products/drk-001-1.jpg', $response->json('data.image_url'));
        $this->assertSame($response->json('data.image_url'), $response->json('data.images.0'));
    }

    public function test_product_without_images_has_empty_lists(): void
    {
        $this->api()->getJson('/api/v1/products/FOD-002')
            ->assertOk()
            ->assertJsonPath('data.image_url', null)
            ->assertJsonPath('data.images', [])
            ->assertJsonPath('data.attributes', []);
    }

    public function test_store_can_list_categories(): void
    {
        Category::where('name', 'بهداشتی')->first()->update(['is_active' => false]);

        $this->api()->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['id', 'name', 'description', 'is_active', 'updated_at']]])
            ->assertJsonPath('data.2.is_active', false);   // غیرفعال‌ها هم می‌آیند
    }

    public function test_categories_require_token(): void
    {
        $this->getJson('/api/v1/categories')->assertStatus(401);
    }

    public function test_changing_category_marks_its_products_as_updated(): void
    {
        $this->travel(-1)->days();
        Product::query()->update(['updated_at' => now()]);   // همه کالاها «دیروز» تغییر کرده‌اند
        $this->travelBack();

        $since = now()->subHour()->toIso8601ZuluString();

        Category::where('name', 'خوراکی')->first()->update(['is_active' => false]);

        // فقط ۳ کالای دسته خوراکی تغییرکرده حساب می‌شوند
        $this->api()->getJson('/api/v1/products?updated_since='.urlencode($since))
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.category.is_active', false);
    }

    // فروشگاه کالا را در سایت خودش غیرفعال می‌کند: فقط ستون فروشگاه عوض می‌شود، نه وضعیت انبار
    public function test_store_can_mark_product_inactive_without_touching_warehouse_status(): void
    {
        $product = Product::where('sku', 'DRK-001')->first();
        $before = $product->updated_at;
        $eventsBefore = \App\Models\SyncEvent::count();

        $this->api()->patchJson('/api/v1/products/DRK-001/store-status', ['is_active' => false])
            ->assertOk()
            ->assertJson(['success' => true, 'data' => ['sku' => 'DRK-001', 'store_is_active' => false]]);

        $product->refresh();
        $this->assertFalse($product->store_is_active);
        $this->assertNotNull($product->store_status_changed_at);
        $this->assertTrue($product->is_active);                         // وضعیت انبار دست‌نخورده
        $this->assertEquals($before, $product->updated_at);              // updated_since تغییر نمی‌کند
        $this->assertSame($eventsBefore, \App\Models\SyncEvent::count()); // رویداد برگشتی ساخته نشد

        $this->api()->patchJson('/api/v1/products/DRK-001/store-status', ['is_active' => true])->assertOk();
        $this->assertTrue($product->fresh()->store_is_active);
    }

    public function test_store_can_mark_category_inactive_without_deactivating_its_products(): void
    {
        $category = Category::first();
        $activeProducts = $category->products()->where('is_active', true)->count();

        $this->api()->patchJson("/api/v1/categories/{$category->id}/store-status", ['is_active' => false])
            ->assertOk()
            ->assertJson(['data' => ['id' => $category->id, 'store_is_active' => false]]);

        $this->assertFalse($category->fresh()->store_is_active);
        $this->assertTrue($category->fresh()->is_active);
        $this->assertSame($activeProducts, $category->products()->where('is_active', true)->count());
    }

    public function test_store_status_validates_input_and_unknown_items(): void
    {
        $this->api()->patchJson('/api/v1/products/DRK-001/store-status', [])->assertStatus(422);
        $this->api()->patchJson('/api/v1/products/DRK-001/store-status', ['is_active' => 'maybe'])->assertStatus(422);
        $this->api()->patchJson('/api/v1/products/NOPE-999/store-status', ['is_active' => false])->assertNotFound();
        $this->api()->patchJson('/api/v1/categories/999999/store-status', ['is_active' => false])->assertNotFound();
        // withToken در همین آزمون روی درخواست‌های بعدی هم می‌ماند؛ برای درخواست بدون توکن هدرها را پاک می‌کنیم
        $this->flushHeaders()->patchJson('/api/v1/products/DRK-001/store-status', ['is_active' => false])->assertStatus(401);
    }
}
