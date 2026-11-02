<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\ApiLog;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private string $token = 'test-token-for-online-store-0000000000000000000000000000000000';

    protected function setUp(): void
    {
        parent::setUp();

        // یک فروشگاه آزمایشی با توکن مشخص (چون توکن واقعی Seeder تصادفی است)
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

    public function test_request_without_token_is_rejected(): void
    {
        $this->getJson('/api/v1/products')
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_request_with_wrong_token_is_rejected(): void
    {
        $this->withToken('wrong-token')->getJson('/api/v1/products')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_inactive_client_is_forbidden(): void
    {
        ApiClient::where('name', 'test-store')->update(['is_active' => false]);

        $this->api()->getJson('/api/v1/products')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'client_inactive');
    }

    public function test_store_can_list_active_products(): void
    {
        $response = $this->api()->getJson('/api/v1/products');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 8)
            ->assertJsonStructure([
                'data' => [['sku', 'name', 'description', 'category' => ['id', 'name'], 'unit',
                    'price', 'image_url', 'is_active', 'available_stock', 'updated_at']],
                'meta' => ['page', 'per_page', 'total', 'last_page'],
            ]);

        $first = $response->json('data.0');
        $this->assertSame('DRK-001', $first['sku']);
        $this->assertSame(150000, $first['price']);
        $this->assertSame(120, $first['available_stock']);

        // اطلاعات داخلی انبار نباید به فروشگاه برسد
        $this->assertArrayNotHasKey('physical_stock', $first);
        $this->assertArrayNotHasKey('reserved_stock', $first);
    }

    public function test_inactive_products_are_hidden_from_initial_list(): void
    {
        Product::where('sku', 'DRK-001')->update(['is_active' => false]);

        $this->api()->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('meta.total', 7);
    }

    public function test_updated_since_returns_only_changed_products_including_inactive(): void
    {
        $this->travel(-1)->days();
        Product::query()->update(['updated_at' => now()]);   // همه کالاها «دیروز» تغییر کرده‌اند
        $this->travelBack();

        $since = now()->subHour()->toIso8601ZuluString();
        Product::where('sku', 'FOD-001')->first()->update(['price' => 200000]);
        Product::where('sku', 'HYG-001')->first()->update(['is_active' => false]);

        $response = $this->api()->getJson('/api/v1/products?updated_since='.urlencode($since));

        $response->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertEqualsCanonicalizing(['FOD-001', 'HYG-001'], array_column($response->json('data'), 'sku'));
    }
        public function test_updated_since_respects_time_zones(): void
    {
        // همه کالاها ۲ ساعت پیش تغییر کرده‌اند
        $this->travel(-2)->hours();
        Product::query()->update(['updated_at' => now()]);
        $this->travelBack();

        // فروشگاه زمان را به UTC می‌فرستد (Z)؛ سامانه با ساعت تهران ذخیره می‌کند
        $since = now()->subHour()->utc()->toIso8601ZuluString();
        Product::where('sku', 'FOD-001')->first()->update(['price' => 200000]);

        // فقط همان یک کالا؛ کالاهای ۲ ساعت پیش نباید بیایند
        $this->api()->getJson('/api/v1/products?updated_since='.urlencode($since))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.sku', 'FOD-001');
    }

    public function test_store_can_get_single_product_by_sku(): void
    {
        $this->api()->getJson('/api/v1/products/FOD-002')
            ->assertOk()
            ->assertJsonPath('data.sku', 'FOD-002')
            ->assertJsonPath('data.available_stock', 8);
    }

    public function test_unknown_sku_returns_not_found(): void
    {
        $this->api()->getJson('/api/v1/products/NOPE-999')
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_invalid_parameters_return_validation_error(): void
    {
        $this->api()->getJson('/api/v1/products?updated_since=not-a-date')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_error');
    }

    public function test_requests_are_logged(): void
    {
        $this->getJson('/api/v1/products');           // بدون توکن (اول، چون هدر توکن در ادامه تست می‌ماند)
        $this->api()->getJson('/api/v1/products');    // با توکن

        $this->assertSame(2, ApiLog::count());

        $ok = ApiLog::where('status_code', 200)->sole();
        $this->assertSame('/api/v1/products', $ok->endpoint);
        $this->assertNotNull($ok->api_client_id);

        $failed = ApiLog::where('status_code', 401)->sole();
        $this->assertNull($failed->api_client_id);
        $this->assertSame('unauthenticated', $failed->error_code);
    }
}