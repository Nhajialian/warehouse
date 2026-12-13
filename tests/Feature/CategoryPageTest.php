<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = BaseSeeder::class;

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($q) => $q->where('name', $role))->firstOrFail();
    }

    private function manager(): User
    {
        return $this->userWithRole('warehouse_manager');
    }

    // یک کالای فعال با یک تصویر در دسته می‌سازد
    private function productWithImage(Category $category): Product
    {
        $product = Product::create([
            'sku' => 'TST-001', 'name' => 'مایع ظرفشویی آزمایشی', 'price' => 1000000,
            'category_id' => $category->id, 'unit_id' => Unit::first()->id, 'min_stock' => 5, 'is_active' => true,
        ]);
        $product->images()->create(['path' => 'products/TST-001.jpg', 'sort_order' => 1]);

        return $product->load('images');
    }

    public function test_manager_can_see_categories(): void
    {
        Category::create(['name' => 'شوینده ظروف', 'is_active' => true]);

        $this->actingAs($this->manager())
            ->get(route('categories.index'))
            ->assertOk()
            ->assertSee('شوینده ظروف');
    }

    public function test_operator_and_admin_cannot_open_categories(): void
    {
        $this->actingAs($this->userWithRole('warehouse_operator'))->get(route('categories.index'))->assertForbidden();
        $this->actingAs($this->userWithRole('system_admin'))->get(route('categories.index'))->assertForbidden();
        $this->actingAs($this->userWithRole('warehouse_operator'))->get(route('categories.create'))->assertForbidden();
    }

    public function test_create_page_opens_with_empty_form(): void
    {
        $this->actingAs($this->manager())
            ->get(route('categories.create'))
            ->assertOk()
            ->assertSee(__('افزودن دسته'));
    }

    public function test_manager_can_create_category_and_returns_to_index(): void
    {
        $this->actingAs($this->manager())
            ->post(route('categories.store'), ['name' => 'خوشبوکننده‌ها', 'description' => 'اسپری و خوشبوکننده هوا', 'is_active' => 1])
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('categories', ['name' => 'خوشبوکننده‌ها', 'is_active' => true]);
    }

    public function test_name_is_required_and_unique(): void
    {
        Category::create(['name' => 'شوینده ظروف', 'is_active' => true]);
        $manager = $this->manager();

        // تعداد دسته‌ها را قبل از درخواست‌ها می‌شماریم (ممکن است داده نمونه هم در دیتابیس تست باشد)
        $before = Category::count();

        $this->actingAs($manager)->post(route('categories.store'), ['name' => ''])->assertSessionHasErrors('name');
        $this->actingAs($manager)->post(route('categories.store'), ['name' => 'شوینده ظروف'])->assertSessionHasErrors('name');

        // هیچ دسته‌ای نباید اضافه شده باشد
        $this->assertSame($before, Category::count());
    }

    public function test_edit_page_shows_current_values(): void
    {
        $category = Category::create(['name' => 'شوینده سطوح', 'description' => 'شیشه‌پاک‌کن و کف‌شوی', 'is_active' => true]);

        $this->actingAs($this->manager())
            ->get(route('categories.edit', $category))
            ->assertOk()
            ->assertSee('شوینده سطوح')
            ->assertSee('شیشه‌پاک‌کن و کف‌شوی');
    }

    public function test_inactive_categories_are_hidden_unless_requested(): void
    {
        Category::create(['name' => 'دسته فعال آزمایشی', 'is_active' => true]);
        Category::create(['name' => 'دسته غیرفعال آزمایشی', 'is_active' => false]);

        $this->actingAs($this->manager())->get(route('categories.index'))
            ->assertSee('دسته فعال آزمایشی')->assertDontSee('دسته غیرفعال آزمایشی');

        $this->actingAs($this->manager())->get(route('categories.index', ['show_inactive' => 1]))
            ->assertSee('دسته فعال آزمایشی')->assertSee('دسته غیرفعال آزمایشی');
    }

    public function test_index_shows_product_thumbnails(): void
    {
        $category = Category::create(['name' => 'شوینده ظروف', 'is_active' => true]);
        $product = $this->productWithImage($category);

        $this->actingAs($this->manager())
            ->get(route('categories.index'))
            ->assertOk()
            ->assertSee($product->images->first()->url, false);
    }

    public function test_edit_preview_shows_product_image_and_count(): void
    {
        $category = Category::create(['name' => 'شوینده ظروف', 'is_active' => true]);
        $product = $this->productWithImage($category);

        $this->actingAs($this->manager())
            ->get(route('categories.edit', $category))
            ->assertOk()
            ->assertSee($product->images->first()->url, false)
            ->assertSee('۱ کالا');
    }

    public function test_manager_can_update_category_keeping_same_name(): void
    {
        $category = Category::create(['name' => 'شوینده ظروف', 'is_active' => true]);

        $this->actingAs($this->manager())
            ->put(route('categories.update', $category), ['name' => 'شوینده ظروف', 'description' => 'توضیح تازه', 'is_active' => 1])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('categories.index'));

        $this->assertSame('توضیح تازه', $category->fresh()->description);
    }

    public function test_toggle_hides_and_shows_category(): void
    {
        $category = Category::create(['name' => 'شوینده ظروف', 'is_active' => true]);
        $manager = $this->manager();

        $this->actingAs($manager)->patch(route('categories.toggle', $category))->assertRedirect(route('categories.index'));
        $this->assertFalse($category->fresh()->is_active);

        $this->actingAs($manager)->patch(route('categories.toggle', $category));
        $this->assertTrue($category->fresh()->is_active);
    }
}