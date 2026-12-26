<?php

namespace Tests\Feature;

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
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AppProductImageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private Product $product;

    private const BASE = 'https://warehouse.test/storage/';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public', ['url' => rtrim(self::BASE, '/')]);
        $this->product = Product::create([
            'sku' => 'APP-IMG-1', 'name' => 'کالا برای آزمون تصویر', 'price' => 100000,
            'category_id' => Category::create(['name' => 'دسته تصویر', 'is_active' => true])->id,
            'unit_id' => Unit::firstOrFail()->id, 'min_stock' => 1, 'is_active' => true,
        ]);
    }

    private function products(string $role = 'warehouse_operator'): TestResponse
    {
        $user = User::factory()->withRole($role)->create();
        [$token] = UserToken::issue($user, 'test');

        return $this->withToken($token)->getJson('/api/v1/app/products?search=APP-IMG-1')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonStructure(['data' => [['sku', 'image_url', 'available_stock']]]);
    }

    public function test_list_still_requires_login_and_includes_null_when_image_is_absent_or_missing(): void
    {
        $this->getJson('/api/v1/app/products')->assertUnauthorized();
        $this->products()->assertJsonPath('data.0.image_url', null);

        $this->product->images()->create(['path' => 'products/missing.jpg']);
        $this->products('warehouse_manager')->assertJsonPath('data.0.image_url', null);
    }

    public function test_first_available_image_is_a_full_url_and_small_images_are_not_enlarged(): void
    {
        $disk = Storage::disk('public');
        foreach (['back.jpg' => 3, 'front view.jpg' => 2] as $file => $order) {
            $disk->put('products/'.$file, UploadedFile::fake()->image($file, 200, 150)->get());
            $this->product->images()->create(['path' => 'products/'.$file, 'sort_order' => $order]);
        }
        $this->product->images()->create(['path' => 'products/missing.jpg', 'sort_order' => 1]);

        $this->artisan('products:thumbnails')->assertSuccessful();
        $this->products()->assertJsonPath('data.0.image_url', self::BASE.'products/front%20view.jpg');
        $this->assertCount(2, $disk->allFiles());
    }

    public function test_legacy_external_image_is_never_downloaded_by_the_server(): void
    {
        Http::fake();
        $url = 'https://example.test/front.png';
        $this->product->images()->create(['path' => $url]);

        $this->artisan('products:thumbnails')->assertSuccessful();
        $this->products()->assertJsonPath('data.0.image_url', $url);
        Http::assertNothingSent();
    }

    public function test_backfill_preserves_aspect_ratio_original_file_and_store_image(): void
    {
        $disk = Storage::disk('public');
        $path = 'products/portrait.png';
        $thumbnail = ProductThumbnail::path($path);
        $bytes = UploadedFile::fake()->image('portrait.png', 600, 900)->get();
        $disk->put($path, $bytes);
        $image = $this->product->images()->create(['path' => $path]);
        $events = SyncEvent::count();

        $this->products()->assertJsonPath('data.0.image_url', self::BASE.$path);
        $disk->assertMissing($thumbnail);
        $this->artisan('products:thumbnails')->assertSuccessful();
        $this->artisan('products:thumbnails')->assertSuccessful();

        $this->products('warehouse_manager')->assertJsonPath('data.0.image_url', self::BASE.$thumbnail);
        $this->assertSame([200, 300, IMAGETYPE_JPEG], array_slice(getimagesize($disk->path($thumbnail)), 0, 3));
        $this->assertSame('public', $disk->getVisibility($thumbnail));
        $this->assertSame($bytes, $disk->get($path));
        $this->assertCount(2, $disk->allFiles());
        $this->assertSame(self::BASE.$path, $image->url);
        $this->assertSame($events, SyncEvent::count());

        touch($disk->path($path), time() + 10);
        $this->products()->assertJsonPath('data.0.image_url', self::BASE.$path);
        $disk->delete($path);
        $this->products()->assertJsonPath('data.0.image_url', null);
    }

    public function test_panel_upload_and_removal_also_manage_the_thumbnail(): void
    {
        $manager = User::factory()->withRole('warehouse_manager')->create();
        $url = route('products.update', $this->product);
        $fields = $this->product->only('name', 'category_id', 'unit_id', 'min_stock', 'is_active');
        $fields['price'] = (int) $this->product->price;
        $this->actingAs($manager)->put($url, $fields + [
            'images' => [UploadedFile::fake()->image('front.jpg', 800, 400)],
        ])->assertSessionHasNoErrors()->assertRedirect(route('products.index'));

        $image = $this->product->images()->sole();
        $thumbnail = ProductThumbnail::path($image->path);
        $disk = Storage::disk('public');
        $disk->assertExists([$image->path, $thumbnail]);
        $this->assertSame([300, 150], array_slice(getimagesize($disk->path($thumbnail)), 0, 2));

        $this->actingAs($manager)->put($url, $fields + ['remove_images' => [$image->id]])
            ->assertSessionHasNoErrors()->assertRedirect(route('products.index'));
        $disk->assertMissing([$image->path, $thumbnail]);
    }
}
