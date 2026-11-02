<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * تست جدول‌های جدید کالا: تصاویر و مشخصات فنی.
 */
class ProductDetailsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_product_has_brand_and_short_description(): void
    {
        $product = Product::where('sku', 'DRK-001')->first();
        $product->update(['brand' => 'دماوند', 'short_description' => 'آب معدنی طبیعی']);

        $this->assertSame('دماوند', $product->fresh()->brand);
        $this->assertSame('آب معدنی طبیعی', $product->fresh()->short_description);
    }

    public function test_images_are_ordered_and_have_full_url(): void
    {
        $product = Product::where('sku', 'DRK-001')->first();
        $product->images()->create(['path' => 'products/drk-001-2.jpg', 'sort_order' => 2]);
        $product->images()->create(['path' => 'products/drk-001-1.jpg', 'sort_order' => 1]);

        $urls = $product->images()->get()->pluck('url')->all();

        $this->assertCount(2, $urls);
        $this->assertStringEndsWith('/storage/products/drk-001-1.jpg', $urls[0]);   // ترتیب درست
        $this->assertStringStartsWith('http', $urls[0]);                           // آدرس کامل
    }

    public function test_specification_name_is_unique_per_product(): void
    {
        $product = Product::where('sku', 'DRK-001')->first();
        $product->specifications()->create(['name' => 'حجم', 'value' => '۱.۵ لیتر']);

        $this->expectException(QueryException::class);
        $product->specifications()->create(['name' => 'حجم', 'value' => '۲ لیتر']);
    }

    public function test_changing_image_or_specification_marks_product_as_updated(): void
    {
        $product = Product::where('sku', 'DRK-001')->first();
        $before = $product->updated_at;

        $this->travel(5)->minutes();
        $product->specifications()->create(['name' => 'حجم', 'value' => '۱.۵ لیتر']);

        $this->assertTrue($product->fresh()->updated_at->gt($before));
    }
}