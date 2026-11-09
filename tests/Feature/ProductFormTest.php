<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Category;
use App\Models\Product;
use App\Models\SyncEvent;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductFormTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = BaseSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        // تصاویر در یک دیسک ساختگی ذخیره می‌شوند، نه در پوشه واقعی پروژه
        Storage::fake('public');
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($q) => $q->where('name', $role))->firstOrFail();
    }

    private function manager(): User
    {
        return $this->userWithRole('warehouse_manager');
    }

    private function category(): Category
    {
        return Category::firstOrCreate(['name' => 'دسته آزمایشی'], ['is_active' => true]);
    }

    // داده یک فرم معتبر
    private function formData(array $override = []): array
    {
        return array_merge([
            'sku' => 'TST-100', 'name' => 'مایع ظرفشویی آزمایشی', 'brand' => 'برند',
            'category_id' => $this->category()->id, 'unit_id' => Unit::first()->id,
            'short_description' => 'توضیح کوتاه', 'description' => 'توضیح کامل',
            'price' => '1,250,000', 'discount_percent' => '10', 'min_stock' => '5', 'is_active' => 1,
            'specs' => [['name' => 'حجم', 'value' => '۷۵۰ میلی‌لیتر'], ['name' => 'رایحه', 'value' => 'لیمو']],
        ], $override);
    }

    // کالای موجود با دو تصویر و یک ویژگی
    private function productWithImages(): Product
    {
        $product = Product::create([
            'sku' => 'TST-200', 'name' => 'کالای موجود', 'price' => 500000, 'category_id' => $this->category()->id,
            'unit_id' => Unit::first()->id, 'min_stock' => 3, 'is_active' => true,
        ]);
        Storage::disk('public')->put('products/a.jpg', 'x');
        Storage::disk('public')->put('products/b.jpg', 'x');
        $product->images()->create(['path' => 'products/a.jpg', 'sort_order' => 1]);
        $product->images()->create(['path' => 'products/b.jpg', 'sort_order' => 2]);
        $product->specifications()->create(['name' => 'حجم', 'value' => '۱ لیتر', 'sort_order' => 1]);

        return $product->fresh(['images', 'specifications']);
    }

    // فرم ویرایش بدون هیچ تغییری (همان مقادیر فعلی)
    private function unchangedData(Product $product): array
    {
        return [
            'name' => $product->name, 'brand' => $product->brand, 'category_id' => $product->category_id,
            'unit_id' => $product->unit_id, 'short_description' => $product->short_description,
            'description' => $product->description, 'price' => (int) $product->price,
            'discount_percent' => $product->discount_percent, 'min_stock' => $product->min_stock, 'is_active' => 1,
            'main_image' => $product->images->first()->id,
            'specs' => $product->specifications->map(fn ($s) => ['name' => $s->name, 'value' => $s->value])->all(),
        ];
    }

    public function test_only_manager_can_open_create_and_edit(): void
    {
        $product = $this->productWithImages();
        $operator = $this->userWithRole('warehouse_operator');

        $this->actingAs($operator)->get(route('products.create'))->assertForbidden();
        $this->actingAs($operator)->get(route('products.edit', $product))->assertForbidden();
        $this->actingAs($operator)->post(route('products.store'), $this->formData())->assertForbidden();

        $this->actingAs($this->manager())->get(route('products.create'))->assertOk()->assertSee(__('افزودن کالا'));
        $this->actingAs($this->manager())->get(route('products.edit', $product))->assertOk()->assertSee('TST-200');
    }

    public function test_manager_can_create_product_with_specs_and_image(): void
    {
        $data = $this->formData(['images' => [UploadedFile::fake()->image('front.jpg', 600, 600)]]);

        $this->actingAs($this->manager())
            ->post(route('products.store'), $data)
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('success');

        $product = Product::where('sku', 'TST-100')->firstOrFail();
        $this->assertSame(1250000, (int) $product->price);          // «1,250,000» درست خوانده شد
        $this->assertSame(10, $product->discount_percent);
        $this->assertSame(0, $product->physical_stock);              // موجودی فقط با سند
        $this->assertSame(['حجم', 'رایحه'], $product->specifications()->orderBy('sort_order')->pluck('name')->all());
                   $image = $product->images()->sole();
        /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = Storage::disk('public');
        $disk->assertExists($image->path);
    }

    public function test_persian_digits_in_price_are_accepted(): void
    {
        $this->actingAs($this->manager())
            ->post(route('products.store'), $this->formData(['price' => '۲٬۰۰۰٬۰۰۰', 'discount_percent' => '۵']));

        $product = Product::where('sku', 'TST-100')->firstOrFail();
        $this->assertSame(2000000, (int) $product->price);
        $this->assertSame(5, $product->discount_percent);
    }

    public function test_sku_is_required_unique_and_latin(): void
    {
        $this->productWithImages();   // TST-200
        $manager = $this->manager();

        $this->actingAs($manager)->post(route('products.store'), $this->formData(['sku' => '']))->assertSessionHasErrors('sku');
        $this->actingAs($manager)->post(route('products.store'), $this->formData(['sku' => 'TST-200']))->assertSessionHasErrors('sku');
        $this->actingAs($manager)->post(route('products.store'), $this->formData(['sku' => 'کد فارسی']))->assertSessionHasErrors('sku');
        $this->actingAs($manager)->post(route('products.store'), $this->formData(['discount_percent' => '120']))->assertSessionHasErrors('discount_percent');
    }

    public function test_duplicate_specification_names_are_rejected(): void
    {
        $data = $this->formData(['specs' => [['name' => 'حجم', 'value' => '۱'], ['name' => 'حجم', 'value' => '۲']]]);

        $this->actingAs($this->manager())->post(route('products.store'), $data)->assertSessionHasErrors('specs.1.name');
    }

    public function test_sku_cannot_be_changed_on_edit(): void
    {
        $product = $this->productWithImages();

        $this->actingAs($this->manager())
            ->put(route('products.update', $product), $this->unchangedData($product) + ['sku' => 'NEW-1'])
            ->assertSessionHasErrors('sku');

        $this->assertSame('TST-200', $product->fresh()->sku);
    }

    public function test_update_can_remove_image_and_change_main_image(): void
    {
        $product = $this->productWithImages();
        [$first, $second] = $product->images->all();
        $data = $this->unchangedData($product);
        $data['main_image'] = $second->id;

        $this->actingAs($this->manager())->put(route('products.update', $product), $data)->assertRedirect(route('products.index'));
        $this->assertSame([$second->id, $first->id], $product->images()->orderBy('sort_order')->pluck('id')->all());

        $data['remove_images'] = [$first->id];
        $this->actingAs($this->manager())->put(route('products.update', $product), $data);
        $this->assertSame([$second->id], $product->images()->pluck('id')->all());
                /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
        $disk = Storage::disk('public');
        $disk->assertMissing('products/a.jpg');
    }

    public function test_update_can_add_more_images_later(): void
    {
        $product = $this->productWithImages();
        $data = $this->unchangedData($product) + ['images' => [UploadedFile::fake()->image('new.png')]];

        $this->actingAs($this->manager())->put(route('products.update', $product), $data);

        $this->assertSame(3, $product->images()->count());
        $this->assertSame($product->images->first()->id, $product->images()->orderBy('sort_order')->first()->id);   // اصلی عوض نشده
    }

    public function test_too_many_images_are_rejected(): void
    {
        $product = $this->productWithImages();   // ۲ تصویر دارد
        $files = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 7));

        $this->actingAs($this->manager())
            ->put(route('products.update', $product), $this->unchangedData($product) + ['images' => $files])
            ->assertSessionHasErrors('images');

        $this->assertSame(2, $product->images()->count());
    }

    public function test_one_save_records_one_sync_event_and_no_change_records_none(): void
    {
        ApiClient::query()->update(['webhook_url' => 'http://connected.test/events', 'is_active' => true]);
        $product = $this->productWithImages();
        SyncEvent::query()->delete();
        $clients = ApiClient::where('is_active', true)->whereNotNull('webhook_url')->count();

        // ذخیره بدون تغییر: هیچ رویدادی
        $this->actingAs($this->manager())->put(route('products.update', $product), $this->unchangedData($product));
        $this->assertSame(0, SyncEvent::count());

        // تغییر قیمت + ویژگی تازه + تصویر تازه در یک ذخیره: فقط یک رویداد برای هر سامانه متصل
        $data = $this->unchangedData($product);
        $data['price'] = '600,000';
        $data['specs'][] = ['name' => 'رنگ', 'value' => 'آبی'];
        $data['images'] = [UploadedFile::fake()->image('c.jpg')];
        $this->actingAs($this->manager())->put(route('products.update', $product), $data);

        $this->assertSame($clients, SyncEvent::count());
        $event = SyncEvent::first();
        $this->assertSame('product_updated', $event->event_type);
        $this->assertSame(600000, $event->payload['price']);
        $this->assertCount(3, $event->payload['images']);
    }
}