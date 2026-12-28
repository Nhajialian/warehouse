<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\StockMovement;
use App\Models\SyncEvent;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AppCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const API = '/api/v1/app';

    private Category $category;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->category = Category::create(['name' => 'شوینده آزمایشی', 'is_active' => true]);
        $this->unit = Unit::where('name', 'عدد')->firstOrFail();
    }

    private function loginAs(string $role = 'warehouse_manager'): void
    {
        $user = User::factory()->withRole($role)->create();
        $this->withToken(UserToken::issue($user, 'catalog-test')[0]);
    }

    private function item(array $extra = []): array
    {
        return $extra + [
            'name' => 'ژل شست‌وشو',
            'brand' => 'نمونه',
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'price' => 250000,
            'min_stock' => 5,
            'discount_percent' => 10,
            'short_description' => 'ژل آزمایشی',
            'description' => 'برای آزمایش فرم کالا',
            'is_active' => true,
        ];
    }

    public function test_all_seven_endpoints_check_role_before_record_lookup_or_validation(): void
    {
        $routes = [
            ['GET', '/units'],
            ['POST', '/categories'],
            ['PUT', '/categories/998877'],
            ['PATCH', '/categories/998877'],
            ['POST', '/products'],
            ['PUT', '/products/UNKNOWN-123'],
            ['PATCH', '/products/UNKNOWN-123'],
        ];
        foreach ($routes as [$method, $url]) {
            $this->json($method, self::API.$url)
                ->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        }
        foreach (['warehouse_operator', 'system_admin'] as $role) {
            $this->loginAs($role);
            foreach ($routes as [$method, $url]) {
                $this->json($method, self::API.$url)->assertForbidden()
                    ->assertJsonPath('success', false)->assertJsonPath('error.code', 'forbidden');
            }
        }
    }

    public function test_operator_reads_the_original_lists_but_cannot_write_even_with_valid_data(): void
    {
        $p = Product::create($this->item(['sku' => 'READ-1']));
        $this->loginAs('warehouse_operator');
        $this->getJson(self::API.'/products?search=READ-1')->assertOk()
            ->assertJsonPath('data.0.sku', $p->sku)->assertJsonMissingPath('data.0.description');
        $this->getJson(self::API.'/categories')->assertOk()->assertJsonMissingPath('data.0.description');
        $this->patchJson(self::API.'/products/READ-1', ['is_active' => false])->assertForbidden();
        $this->putJson(self::API.'/categories/'.$this->category->id, ['name' => 'ویرایش'])->assertForbidden();
        $this->postJson(self::API.'/products', $this->item(['sku' => 'OP-1']))->assertForbidden();
        $this->assertTrue($p->fresh()->is_active);
        $this->assertSame($this->category->name, $this->category->fresh()->name);
        $this->assertDatabaseMissing('products', ['sku' => 'OP-1']);
    }

    public function test_category_create_update_and_explicit_patch_preserve_fields_and_sync_once(): void
    {
        $this->loginAs();
        $client = ApiClient::firstOrFail();
        $client->update(['webhook_url' => 'https://store.example.test/webhook']);
        $res = $this->postJson(self::API.'/categories', ['name' => 'شوینده دست', 'description' => 'آزمایشی'])
            ->assertCreated()->assertJsonPath('success', true)->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.products_count', 0);
        $id = $res->json('data.id');
        $url = self::API.'/categories/'.$id;
        $this->putJson($url, ['name' => 'شوینده دست', 'description' => 'تغییر توضیح'])
            ->assertOk()->assertJsonPath('data.description', 'تغییر توضیح');
        $this->putJson($url, ['name' => 'شوینده صورت'])->assertOk()
            ->assertJsonPath('data.description', 'تغییر توضیح');
        foreach ([false, false, true] as $active) {
            $this->patchJson($url, ['is_active' => $active])->assertOk()
                ->assertJsonPath('data.is_active', $active)->assertJsonPath('data.name', 'شوینده صورت');
        }
        $this->assertSame(1, $client->syncEvents()->where('event_type', 'category_created')->count());
        $this->assertSame(4, $client->syncEvents()->where('event_type', 'category_updated')->count());
        $this->getJson(self::API.'/categories')->assertOk()
            ->assertJsonFragment(['id' => $id, 'description' => 'تغییر توضیح']);
        $this->postJson(self::API.'/categories', ['name' => 'شوینده صورت'])->assertUnprocessable();
        $this->putJson($url, ['name' => $this->category->name])->assertUnprocessable();
    }

    public function test_units_and_product_creation_require_a_receipt_before_stock_exists(): void
    {
        $this->loginAs();
        $this->getJson(self::API.'/units')->assertOk()->assertJsonPath('success', true)
            ->assertJsonFragment(['id' => $this->unit->id, 'name' => 'عدد', 'is_active' => true]);
        $before = StockMovement::count();
        $this->postJson(self::API.'/products', $this->item(['sku' => '0']))->assertCreated()
            ->assertJsonPath('data.sku', '0')->assertJsonPath('data.image_url', null)
            ->assertJsonPath('data.unit_id', $this->unit->id)->assertJsonPath('data.category_id', $this->category->id)
            ->assertJsonPath('data.final_price', 225000)
            ->assertJsonPath('data.physical_stock', 0)->assertJsonPath('data.reserved_stock', 0)
            ->assertJsonPath('data.available_stock', 0);
        $this->assertSame($before, StockMovement::count());
        $this->postJson(self::API.'/documents', ['type' => 'purchase_receipt', 'items' => [['sku' => '0', 'quantity' => 7]]])
            ->assertCreated()->assertJsonPath('data.status', 'approved');
        $this->patchJson(self::API.'/products/0', ['is_active' => false])->assertOk()
            ->assertJsonPath('data.is_active', false)->assertJsonPath('data.physical_stock', 7);
        $this->assertSame($before + 1, StockMovement::count());
    }

    public function test_product_edit_preserves_stock_images_specs_and_omitted_fields(): void
    {
        $p = Product::create($this->item(['sku' => 'CAT-1']));
        $p->forceFill(['physical_stock' => 20, 'reserved_stock' => 8])->saveQuietly();
        $p->images()->create(['path' => 'https://cdn.example.test/cat.jpg', 'sort_order' => 1]);
        $p->specifications()->create(['name' => 'حجم', 'value' => '۵۰۰', 'sort_order' => 1]);
        $this->loginAs();
        $unit = Unit::where('id', '!=', $this->unit->id)->firstOrFail();
        $category = Category::create(['name' => 'دسته تازه', 'is_active' => true]);
        $new = [
            'name' => 'ژل جدید', 'category_id' => $category->id, 'unit_id' => $unit->id,
            'price' => 350000, 'min_stock' => 12,
        ];
        $this->putJson(self::API.'/products/CAT-1', $new)->assertOk()
            ->assertJsonPath('data.final_price', 315000)->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.physical_stock', 20)->assertJsonPath('data.reserved_stock', 8)
            ->assertJsonPath('data.available_stock', 12)->assertJsonPath('data.image_url', 'https://cdn.example.test/cat.jpg');
        $this->assertTrue(StockAlert::open()->where('product_id', $p->id)->exists());
        $this->assertSame('۵۰۰', $p->specifications()->firstOrFail()->value);
        $this->getJson(self::API.'/products?search=CAT-1')->assertOk()
            ->assertJsonPath('data.0.name', $new['name'])->assertJsonPath('data.0.brand', $p->brand)
            ->assertJsonPath('data.0.category_id', $category->id)->assertJsonPath('data.0.unit_id', $unit->id)
            ->assertJsonPath('data.0.short_description', $p->short_description)
            ->assertJsonPath('data.0.description', $p->description);
    }

    public function test_patch_is_idempotent_and_obeys_category_rules(): void
    {
        $this->loginAs();
        $p = Product::create($this->item(['sku' => 'ACTIVE-1']));
        $off = Product::create($this->item(['sku' => 'MANUAL-1', 'is_active' => false]));
        $cat = self::API.'/categories/'.$this->category->id;
        $url = self::API.'/products/ACTIVE-1';
        $this->patchJson($cat, ['is_active' => false])->assertOk()->assertJsonPath('data.products_count', 2);
        $this->assertFalse($p->fresh()->is_active);
        $this->patchJson($url, ['is_active' => true])->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_error');
        $this->putJson($url, $this->item())->assertUnprocessable();
        $new = $this->item(['sku' => 'BLOCKED']);
        unset($new['is_active']);
        $this->postJson(self::API.'/products', $new)->assertUnprocessable();
        $this->patchJson($cat, ['is_active' => true])->assertOk();
        $this->assertTrue($p->fresh()->is_active);
        $this->assertFalse($off->fresh()->is_active);
        foreach ([false, false, true, true] as $active) {
            $this->patchJson($url, ['is_active' => $active])->assertOk()
                ->assertJsonPath('data.is_active', $active)->assertJsonPath('data.discount_percent', 10);
        }
    }

    public function test_direct_stock_edits_sku_changes_unknown_fields_and_deletes_are_not_allowed(): void
    {
        $this->loginAs();
        $url = self::API.'/products';
        $p = Product::create($this->item(['sku' => 'SAFE-1']));
        foreach (['physical_stock', 'reserved_stock', 'available_stock', 'initial_stock', 'quantity', 'stock', 'external_id', 'images', 'specs'] as $field) {
            $this->postJson($url, $this->item(['sku' => 'NOT-ALLOWED', $field => 0]))
                ->assertUnprocessable()->assertJsonPath('error.code', 'validation_error')
                ->assertJsonStructure(['error' => ['details' => [$field]]]);
            $this->putJson($url.'/SAFE-1', $this->item([$field => 5]))->assertUnprocessable();
        }
        $this->putJson($url.'/SAFE-1', $this->item(['sku' => 'NEW']))->assertUnprocessable();
        $this->assertDatabaseMissing('products', ['sku' => 'NOT-ALLOWED']);
        foreach ([$url.'/SAFE-1', self::API.'/categories/'.$this->category->id] as $path) {
            foreach ([[], ['is_active' => null], ['is_active' => 'false'], ['is_active' => 1], ['is_active' => false, 'name' => 'Test']] as $invalid) {
                $this->patchJson($path, $invalid)->assertUnprocessable()->assertJsonPath('success', false);
            }
            $this->deleteJson($path)->assertMethodNotAllowed();
        }
        $this->assertTrue($this->category->fresh()->is_active);
        $this->assertTrue($p->fresh()->is_active);
        $this->assertSame('SAFE-1', $p->fresh()->sku);
        $this->assertSame(0, $p->fresh()->physical_stock);
    }

    public function test_validation_and_not_found_use_the_existing_envelope(): void
    {
        $this->loginAs();
        $url = self::API.'/products';
        $inactive = Unit::create(['name' => 'واحد غیرفعال', 'is_active' => false]);
        $this->postJson($url, $this->item())->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['sku']]]);
        foreach ([
            ['name' => null], ['brand' => str_repeat('a', 101)], ['sku' => 'bad sku'], ['price' => -1],
            ['min_stock' => -1], ['price' => true], ['discount_percent' => 100], ['category_id' => 9876543],
            ['unit_id' => $inactive->id], ['unit_id' => 991199], ['is_active' => 'false'],
        ] as $invalid) {
            $this->postJson($url, $this->item($invalid + ['sku' => 'BAD']))
                ->assertUnprocessable()->assertJsonPath('error.code', 'validation_error');
        }
        $this->patchJson($url.'/UNKNOWN-CODE', ['is_active' => false])->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');
        $this->putJson(self::API.'/categories/9838999', ['name' => 'جدید'])
            ->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_sync_uses_one_event_per_real_change_and_updates_no_other_column(): void
    {
        $this->loginAs();
        $client = ApiClient::firstOrFail();
        $client->update(['webhook_url' => 'https://store.example.test/webhook']);
        $url = self::API.'/products';
        $data = $this->item(['sku' => 'SYNC-100']);
        unset($data['is_active'], $data['discount_percent']);
        $this->postJson($url, $data)->assertCreated()->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.discount_percent', 0);
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonPath('error.code', 'validation_error');
        $this->putJson($url.'/SYNC-100', $this->item(['name' => 'نام دوم', 'description' => null]))
            ->assertOk()->assertJsonPath('data.description', null);
        $this->patchJson($url.'/SYNC-100', ['is_active' => false])->assertOk();
        $this->patchJson($url.'/SYNC-100', ['is_active' => false])->assertOk();
        $events = $client->syncEvents()->where('product_id', Product::where('sku', 'SYNC-100')->firstOrFail()->id)
            ->orderBy('id')->get();
        $this->assertSame(['product_created', 'product_updated', 'product_updated'], $events->pluck('event_type')->all());
        $this->assertSame(0, $events[0]->payload['available_stock']);
        $this->assertFalse($events[2]->payload['is_active']);
        $this->assertSame('نام دوم', $events[2]->payload['name']);
        $this->assertSame('pending', $events[2]->status);
        Http::assertNothingSent();
    }

    public function test_store_token_cannot_manage_catalog_and_shop_routes_remain_separate(): void
    {
        $token = bin2hex(random_bytes(16));
        ApiClient::firstOrFail()->update(['token_hash' => hash('sha256', $token)]);
        $this->withToken($token)->getJson('/api/v1/categories')->assertOk();
        $this->postJson(self::API.'/categories', ['name' => 'ارسال از فروشگاه'])
            ->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $this->postJson('/api/v1/products', $this->item(['sku' => 'SHOP-1']))->assertMethodNotAllowed();
        $this->assertDatabaseMissing('categories', ['name' => 'ارسال از فروشگاه']);
        $this->assertDatabaseMissing('products', ['sku' => 'SHOP-1']);
    }

    public function test_failed_sync_rolls_back_the_category_and_its_products(): void
    {
        $this->loginAs();
        $p = Product::create($this->item(['sku' => 'TX-1']));
        $client = ApiClient::firstOrFail();
        $client->update(['webhook_url' => 'https://store.example.test/webhook']);
        $before = $client->syncEvents()->count();
        SyncEvent::creating(function (SyncEvent $event) {
            if ($event->event_type === 'product_updated') {
                throw new \RuntimeException('Simulated outbox failure');
            }
        });
        $this->patchJson(self::API.'/categories/'.$this->category->id, ['is_active' => false])
            ->assertStatus(500)->assertJsonPath('error.code', 'server_error');
        $this->assertTrue($this->category->fresh()->is_active);
        $this->assertTrue($p->fresh()->is_active);
        $this->assertSame($before, $client->syncEvents()->count());
    }

    public function test_reassignment_clears_the_old_category_flag_without_activating_the_product(): void
    {
        $this->loginAs();
        $p = Product::create($this->item(['sku' => 'MOVE-1']));
        $new = Category::create(['name' => 'گروه دوم', 'is_active' => true]);
        $this->patchJson(self::API.'/categories/'.$this->category->id, ['is_active' => false])->assertOk();
        $this->assertTrue($p->fresh()->deactivated_by_category);
        $this->putJson(self::API.'/products/MOVE-1', $this->item(['category_id' => $new->id, 'is_active' => false]))
            ->assertOk()->assertJsonPath('data.is_active', false);
        $this->assertFalse($p->fresh()->deactivated_by_category);
        $this->patchJson(self::API.'/categories/'.$new->id, ['is_active' => false])->assertOk();
        $this->patchJson(self::API.'/categories/'.$new->id, ['is_active' => true])->assertOk();
        $this->assertFalse($p->fresh()->is_active);
    }
}
