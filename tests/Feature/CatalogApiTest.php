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
}