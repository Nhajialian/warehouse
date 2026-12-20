<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    // ساخت کالای آزمایشی با موجودی دلخواه (بدون ثبت رویداد همگام‌سازی)
    private function product(string $sku, int $physical, int $reserved, int $min): Product
    {
        $product = Product::create([
            'sku' => $sku,
            'name' => "کالای {$sku}",
            'price' => 1000,
            'min_stock' => $min,
            'category_id' => Category::firstOrFail()->id,
            'unit_id' => Unit::firstOrFail()->id,
        ]);
        $product->forceFill(['physical_stock' => $physical, 'reserved_stock' => $reserved])->saveQuietly();

        return $product;
    }

    // مدیر انبار داشبورد انبار را می‌بیند
    public function test_manager_sees_warehouse_dashboard(): void
    {
        $manager = User::factory()->withRole('warehouse_manager')->create();

        $this->actingAs($manager)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('کالاهای کم‌موجودی')
            ->assertSee('آخرین گردش‌های موجودی')
            ->assertSee('منتظر تأیید شما')
            ->assertDontSee('آخرین درخواست‌های API');
    }

    // اپراتور فقط اسناد خودش را در انتظار تأیید می‌بیند
    public function test_operator_sees_own_pending_documents_title(): void
    {
        $operator = User::factory()->withRole('warehouse_operator')->create();

        $this->actingAs($operator)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('اسناد من در انتظار تأیید')
            ->assertDontSee('منتظر تأیید شما');
    }

    // مدیر سیستم داشبورد فنی می‌بیند، نه داشبورد انبار
    public function test_admin_sees_system_dashboard(): void
    {
        $admin = User::factory()->withRole('system_admin')->create();

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('آخرین درخواست‌های API')
            ->assertSee('کاربران سامانه')
            ->assertDontSee('هشدار کم‌موجودی');
    }

    // کم‌موجودی بر اساس «قابل فروش» حساب می‌شود، نه موجودی فیزیکی
    public function test_low_stock_uses_available_stock(): void
    {
        $this->product('LOW-RESERVED', physical: 10, reserved: 8, min: 5);   // قابل فروش ۲ ≤ ۵ → کم‌موجودی
        $this->product('OK-STOCK', physical: 10, reserved: 0, min: 5);       // قابل فروش ۱۰ > ۵ → عادی

        $manager = User::factory()->withRole('warehouse_manager')->create();
        $response = $this->actingAs($manager)->get(route('dashboard'));

        $low = $response->viewData('lowStockProducts')->pluck('sku');
        $this->assertContains('LOW-RESERVED', $low);
        $this->assertNotContains('OK-STOCK', $low);
    }

    // کارت‌های آماری داشبورد به صفحه مربوطه لینک دارند؛ اپراتور به رزروها (فقط مدیر) لینک ندارد
    public function test_stat_cards_link_to_their_pages(): void
    {
        $manager = User::factory()->withRole('warehouse_manager')->create();
        $this->actingAs($manager)->get(route('dashboard'))
            ->assertSee(route('products.index', ['tab' => 'low']), false)
            ->assertSee(route('reservations.index', ['tab' => 'active']), false)
            ->assertSee(route('documents.index', ['tab' => 'pending']), false);

        $operator = User::factory()->withRole('warehouse_operator')->create();
        $this->actingAs($operator)->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('products.index', ['tab' => 'low']), false)
            ->assertDontSee(route('reservations.index', ['tab' => 'active']), false);
    }

    // نمودار حلقه‌ای: ناموجود و کم‌موجودی جدا شمرده می‌شوند و بقیه «موجود» است
    public function test_stock_donut_splits_available_low_and_out(): void
    {
        $base = Product::where('is_active', true)->count();
        $this->product('DON-OK', physical: 50, reserved: 0, min: 5);
        $this->product('DON-LOW', physical: 10, reserved: 7, min: 5);   // قابل فروش ۳ ≤ ۵
        $this->product('DON-OUT', physical: 4, reserved: 4, min: 5);    // قابل فروش ۰

        $manager = User::factory()->withRole('warehouse_manager')->create();
        $stats = $this->actingAs($manager)->get(route('dashboard'))->assertOk()->assertSee('stock-donut', false)->viewData('stats');

        $this->assertSame($base + 3, $stats['activeProducts']);
        $this->assertGreaterThanOrEqual(1, $stats['outStock']);
        $this->assertGreaterThanOrEqual(1, $stats['lowOnlyStock']);
        // تعداد کل کالاهای نیازمند تأمین برابر مجموع کم‌موجودی و ناموجود است
        $this->assertSame($stats['lowStock'], $stats['lowOnlyStock'] + $stats['outStock']);
    }

    public function test_low_stock_card_excludes_out_of_stock_products(): void
    {
        $this->product('CARD-LOW', physical: 10, reserved: 7, min: 5);
        $this->product('CARD-OUT', physical: 4, reserved: 4, min: 5);

        $manager = User::factory()->withRole('warehouse_manager')->create();
        $response = $this->actingAs($manager)->get(route('dashboard'))->assertOk();
        $stats = $response->viewData('stats');
        $this->assertGreaterThanOrEqual(1, $stats['outStock']);
        $expected = \App\Support\Fa::number($stats['lowOnlyStock']);

        $this->assertMatchesRegularExpression(
            '/<div class="stat-value">\s*'
            . preg_quote((string) $expected, '/')
            . '\s*<\/div>\s*<div class="stat-label">کالاهای کم‌موجودی<\/div>/u',
            $response->getContent()
        );
    }

    public function test_out_of_stock_card_shows_correct_count_and_link(): void
    {
        $before = Product::where('is_active', true)
            ->whereRaw('physical_stock - reserved_stock <= 0')
            ->count();

        $this->product('CARD-ZERO', physical: 20, reserved: 20, min: 5);
        $this->product('CARD-EMPTY', physical: 0, reserved: 0, min: 5);
        $this->product('CARD-SMALL', physical: 3, reserved: 0, min: 5);

        $manager = User::factory()->withRole('warehouse_manager')->create();
        $response = $this->actingAs($manager)->get(route('dashboard'))->assertOk();
        $stats = $response->viewData('stats');
        $this->assertSame($before + 2, $stats['outStock']);
        $expected = \App\Support\Fa::number($before + 2);
        $url = route('products.index', ['tab' => 'out']);

        $this->assertMatchesRegularExpression(
            '~<a\s+href="' . preg_quote($url, '~') . '"[^>]*>'
            . '(?:(?!</a>).)*?'
            . '<div class="stat-value">\s*'
            . preg_quote((string) $expected, '~')
            . '\s*</div>\s*'
            . '<div class="stat-label">کالاهای ناموجود</div>~su',
            $response->getContent()
        );
    }
}
