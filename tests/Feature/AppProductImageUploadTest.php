<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Category;
use App\Models\Product;
use App\Models\SyncEvent;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserToken;
use App\Services\ProductThumbnail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AppProductImageUploadTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const ENDPOINT = '/api/v1/app/products/PHOTO-1/image';

    private const BASE = 'https://warehouse.test/storage/';

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Storage::fake('public', ['url' => rtrim(self::BASE, '/')]);
        $this->withHeader('Accept', 'application/json');
        $this->product = Product::create([
            'sku' => 'PHOTO-1', 'name' => 'کالای آزمایشی', 'price' => 100000,
            'category_id' => Category::create(['name' => 'دسته آزمایشی', 'is_active' => true])->id,
            'unit_id' => Unit::firstOrFail()->id, 'min_stock' => 3, 'is_active' => true,
        ]);
    }

    private function loginAs(string $role = 'warehouse_manager'): void
    {
        $user = User::factory()->withRole($role)->create();
        $this->withToken(UserToken::issue($user, 'upload-test')[0]);
    }

    private function addOldImage(string $filename, int $order): void
    {
        $path = 'products/'.$filename;
        Storage::disk('public')->put($path, UploadedFile::fake()->image($filename)->get());
        $this->product->images()->create(['path' => $path, 'sort_order' => $order]);
    }

    public function test_app_login_is_required_and_shop_token_is_not_accepted(): void
    {
        $this->post(self::ENDPOINT)->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $token = bin2hex(random_bytes(16));
        ApiClient::firstOrFail()->update(['token_hash' => hash('sha256', $token)]);
        $this->withToken($token)->post(self::ENDPOINT, ['image' => UploadedFile::fake()->image('x.png')])
            ->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_operator_and_admin_are_forbidden_before_validation_and_lookup(): void
    {
        foreach (['warehouse_operator', 'system_admin'] as $role) {
            $this->loginAs($role);
            $this->post(self::ENDPOINT, ['image' => UploadedFile::fake()->image('valid.jpg')])
                ->assertForbidden()->assertJsonPath('success', false)->assertJsonPath('error.code', 'forbidden');
            $this->post('/api/v1/app/products/UNKNOWN/image')->assertForbidden()->assertJsonPath('error.code', 'forbidden');
        }
        $this->assertSame(0, $this->product->images()->count());
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_missing_product_returns_404_and_leaves_no_files(): void
    {
        $this->loginAs();
        $this->post('/api/v1/app/products/MISSING/image', ['image' => UploadedFile::fake()->image('test.jpg')])
            ->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_large_photo_returns_a_public_thumbnail_also_visible_in_the_product_list(): void
    {
        $this->loginAs();
        $file = UploadedFile::fake()->image('front.png', 600, 900);
        $url = $this->post(self::ENDPOINT, ['image' => $file])
            ->assertCreated()->assertJsonPath('success', true)->assertJsonPath('data.sku', 'PHOTO-1')
            ->json('data.image_url');
        $image = $this->product->images()->sole();
        $preview = ProductThumbnail::path($image->path);
        $disk = Storage::disk('public');
        $disk->assertExists([$image->path, $preview]);
        $this->assertSame(self::BASE.$preview, $url);
        $this->assertSame([200, 300], array_slice(getimagesize($disk->path($preview)), 0, 2));
        $this->assertSame($file->get(), $disk->get($image->path));
        $this->loginAs('warehouse_operator');
        $this->getJson('/api/v1/app/products?search=PHOTO-1')->assertOk()->assertJsonPath('data.0.image_url', $url);
    }

    public function test_small_jpeg_at_limit_uses_original_and_oversize_is_rejected(): void
    {
        $this->loginAs();
        $this->post(self::ENDPOINT, ['image' => UploadedFile::fake()->image('a.jpeg')->size(2048)])
            ->assertCreated()->assertJsonPath('data.image_url', self::BASE.$this->product->images()->sole()->path);
        $this->post(self::ENDPOINT, ['image' => UploadedFile::fake()->image('b.jpg')->size(2049)])
            ->assertUnprocessable()->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['image']]]);
        $this->assertCount(1, Storage::disk('public')->allFiles());
        $this->assertSame(1, $this->product->images()->count());
    }

    public function test_small_webp_is_accepted(): void
    {
        $this->loginAs();
        // A 1x1 WebP fixture also works when GD cannot encode WebP.
        $file = UploadedFile::fake()->createWithContent('tiny.webp', base64_decode('UklGRh4AAABXRUJQVlA4TBEAAAAvAAAAAAfQ//73v/+BiOh/AAA='));
        $this->post(self::ENDPOINT, ['image' => $file])->assertCreated()
            ->assertJsonPath('data.image_url', self::BASE.$this->product->images()->sole()->path);
    }

    public function test_missing_bad_or_multiple_files_are_rejected(): void
    {
        $this->loginAs();
        foreach ([
            [], ['image' => 'https://example.test/x.jpg'],
            ['image' => [UploadedFile::fake()->image('x.jpg')]],
            ['image' => UploadedFile::fake()->image('file.gif')],
            ['image' => UploadedFile::fake()->createWithContent('x.jpg', 'invalid image')],
        ] as $body) {
            $this->post(self::ENDPOINT, $body)->assertUnprocessable()->assertJsonPath('success', false)
                ->assertJsonPath('error.code', 'validation_error')->assertJsonStructure(['error' => ['details' => ['image']]]);
        }
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_upload_cannot_modify_stock_or_catalog_fields(): void
    {
        $this->loginAs();
        $this->post(self::ENDPOINT, [
            'image' => UploadedFile::fake()->image('x.png'), 'physical_stock' => 50, 'price' => 10,
        ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['physical_stock', 'price']]]);
        $this->assertDatabaseHas('products', ['sku' => 'PHOTO-1', 'price' => 100000, 'physical_stock' => 0]);
        $this->assertEmpty(Storage::disk('public')->allFiles());
    }

    public function test_new_primary_preserves_gallery_order_and_queues_one_product_update(): void
    {
        $this->loginAs();
        $this->addOldImage('back.jpg', 7);
        $this->addOldImage('front.jpg', 0);
        $client = ApiClient::firstOrFail();
        $client->update(['webhook_url' => 'https://store.example.test/webhook']);
        $before = $client->syncEvents()->count();
        $time = $this->product->fresh()->updated_at;
        $this->travel(2)->seconds();
        $response = $this->post(self::ENDPOINT, ['image' => UploadedFile::fake()->image('new.jpg')])->assertCreated();
        $images = $this->product->images()->get();
        $this->assertCount(3, $images);
        $this->assertSame(['products/front.jpg', 'products/back.jpg'], $images->slice(1)->pluck('path')->all());
        Storage::disk('public')->assertExists($images->pluck('path')->all());
        $response->assertJsonPath('data.image_url', $images->first()->url);
        $this->assertTrue($this->product->fresh()->updated_at->gt($time));
        $this->assertDatabaseHas('products', ['sku' => 'PHOTO-1', 'physical_stock' => 0, 'reserved_stock' => 0, 'price' => 100000]);
        $this->assertSame($before + 1, $client->syncEvents()->count());
        $event = $client->syncEvents()->latest('id')->firstOrFail();
        $this->assertSame('product_updated', $event->event_type);
        $this->assertSame('pending', $event->status);
        $this->assertSame($images->first()->url, $event->payload['image_url']);
        $this->assertSame($images->pluck('url')->all(), $event->payload['images']);
        Http::assertNothingSent();
    }

    public function test_eighth_upload_succeeds_and_ninth_preserves_everything(): void
    {
        $this->loginAs();
        for ($i = 1; $i <= 7; $i++) {
            $this->addOldImage("old-$i.jpg", $i);
        }
        $this->post(self::ENDPOINT, ['image' => UploadedFile::fake()->image('eight.png')])->assertCreated();
        $paths = $this->product->images()->pluck('path')->all();
        $this->post(self::ENDPOINT, ['image' => UploadedFile::fake()->image('nine.png')])
            ->assertUnprocessable()->assertJsonPath('error.code', 'validation_error')
            ->assertJsonStructure(['error' => ['details' => ['image']]]);
        $this->assertCount(8, Storage::disk('public')->allFiles());
        $this->assertSame($paths, $this->product->images()->pluck('path')->all());
    }

    public function test_sync_failure_rolls_back_order_and_removes_only_the_new_file(): void
    {
        $this->loginAs();
        $this->addOldImage('old.jpg', 0);
        ApiClient::firstOrFail()->update(['webhook_url' => 'https://store.example.test/webhook']);
        SyncEvent::creating(function (SyncEvent $event) {
            if ($event->event_type === 'product_updated') {
                throw new \RuntimeException('Simulated sync failure');
            }
        });
        $this->post(self::ENDPOINT, ['image' => UploadedFile::fake()->image('failed.png', 500, 300)])
            ->assertStatus(500)->assertJsonPath('error.code', 'server_error');
        $this->assertSame(['products/old.jpg'], Storage::disk('public')->allFiles());
        $this->assertSame(0, $this->product->images()->sole()->sort_order);
    }
}
