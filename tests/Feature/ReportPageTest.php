<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportController;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportService;
use App\Services\StockService;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = BaseSeeder::class;

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($q) => $q->where('name', $role))->firstOrFail();
    }

    // دسته جدا تا کالاهای نمونه احتمالی دیتابیس آزمایشی در نتیجه نیایند
    private function category(): Category
    {
        return Category::firstOrCreate(['name' => 'دسته گزارش'], ['is_active' => true]);
    }

    private function product(string $sku, int $physical): Product
    {
        $product = Product::create([
            'sku' => $sku, 'name' => "کالای {$sku}", 'price' => 100000, 'category_id' => $this->category()->id,
            'unit_id' => Unit::first()->id, 'min_stock' => 2, 'is_active' => true,
        ]);
        $product->forceFill(['physical_stock' => $physical])->saveQuietly();

        return $product;
    }

    // سند تأییدشده مدیر انبار (خروج یا ورود)، تا گردش واقعی ثبت شود
    private function document(string $type, Product $product, int $quantity): void
    {
        app(StockService::class)->createDocument($type, [['product_id' => $product->id, 'quantity' => $quantity]], $this->userWithRole('warehouse_manager'), approveNow: true);
    }

    private function report(string $type, array $query = [])
    {
        return $this->actingAs($this->userWithRole('warehouse_manager'))
            ->get(route('reports.index', ['type' => $type, 'category' => $this->category()->id, ...$query]));
    }

    public function test_only_manager_can_see_reports_and_every_type_opens(): void
    {
        $product = $this->product('RPT-001', 20);
        $this->document('offline_sale', $product, 5);

        foreach (array_keys(ReportController::TYPES) as $type) {
            foreach (ReportController::RANGES as $days) {
                $this->report($type, ['days' => $days])->assertOk();
            }
        }

        foreach (['warehouse_operator', 'system_admin'] as $role) {
            $this->actingAs($this->userWithRole($role))->get(route('reports.index'))->assertForbidden();
        }
    }

    public function test_forecast_uses_real_outflow_and_suggests_order(): void
    {
        $sold = $this->product('RPT-SOLD', 40);
        $this->document('offline_sale', $sold, 30);          // قابل فروش ۱۰، میانگین ۳۰ ÷ ۳۰ روز = ۱ در روز

        $counted = $this->product('RPT-COUNT', 40);
        $this->document('adjustment_decrease', $counted, 5);  // اصلاح شمارش، خروج واقعی نیست

        $rows = $this->report('forecast', ['days' => 30])->viewData('data');
        $row = $rows->firstWhere('product.sku', 'RPT-SOLD');

        $this->assertEquals(1.0, $row->daily);
        $this->assertEquals(10.0, $row->daysLeft);
        $this->assertSame(4, $row->suggest);                 // ۱ × ۱۴ روز − ۱۰
        $this->assertNull($rows->firstWhere('product.sku', 'RPT-COUNT'));
    }

    public function test_suggested_quantity_is_prefilled_in_receipt_form(): void
    {
        $product = $this->product('RPT-001', 10);

        $this->actingAs($this->userWithRole('warehouse_manager'))
            ->get(route('documents.create', ['type' => 'purchase_receipt', 'product' => 'RPT-001', 'qty' => 4]))
            ->assertOk()
            ->assertSee('"product_id":'.$product->id.',"quantity":"4"', false);
    }

    public function test_flow_movers_and_discrepancies_show_real_data(): void
    {
        $product = $this->product('RPT-001', 0);
        $this->document('purchase_receipt', $product, 20);
        $this->document('offline_sale', $product, 6);
        $this->document('adjustment_decrease', $product, 1);

        $flow = $this->report('flow', ['days' => 7])->viewData('data');
        $today = $flow->last();
        $this->assertTrue($today->date->isToday());
        $this->assertSame(20, $today->in);
        $this->assertSame(7, $today->out);                   // فروش ۶ + اصلاح ۱

        $movers = $this->report('movers')->viewData('data');
        $this->assertSame('RPT-001', $movers['top']->first()->sku);
        $this->assertSame(6, $movers['top']->first()->out_qty);

        $this->report('discrepancies')->assertSee('RPT-001')->assertSee(__('کسری'));

        $byType = $this->report('bytype')->viewData('data')->keyBy('kind');
        $this->assertSame(20, $byType['receipt']->qty);
        $this->assertSame(6, $byType['offline_sale']->qty);
        $this->assertSame(1, $byType['adjustment_decrease']->qty);
    }

    public function test_product_forecast_uses_the_same_calendar_days_as_the_panel(): void
    {
        $now = now()->startOfDay()->addHours(12);
        $product = $this->product('RPT-BORDER', 100);
        $start = $now->copy()->subDays(29)->startOfDay();
        $this->travelTo($start->copy()->subSecond());
        $this->document('offline_sale', $product, 60);
        $this->travelTo($start);
        $this->document('offline_sale', $product, 30);
        $this->travelTo($now);
        $panel = $this->report('forecast', ['days' => 30])->viewData('data')->firstWhere('product.sku', $product->sku);
        $single = app(ReportService::class)->productForecast($product->fresh());
        $this->assertEquals(1.0, $panel->daily);
        $this->assertEquals($panel->daily, $single->daily);
        $this->assertSame($panel->suggest, $single->suggest);
    }

    public function test_low_counts_match_the_catalog_and_keep_out_of_stock_in_the_supply_list(): void
    {
        $category = $this->category();
        $this->product('RPT-LOW', 2);
        $this->product('RPT-OUT', 3)->forceFill(['reserved_stock' => 3])->saveQuietly();
        $this->product('RPT-ZERO', 0);
        $this->product('RPT-OK', 4);
        $this->product('RPT-OFF', 1)->update(['is_active' => false]);

        $counts = $this->actingAs($this->userWithRole('warehouse_manager'))
            ->get(route('products.index', ['category' => $category->id]))->assertOk()->viewData('counts');
        $this->assertSame(1, $counts['low']);
        $this->assertSame(2, $counts['out']);
        $report = $this->report('stock')->assertOk()->viewData('data')->sole();
        $this->assertSame(1, $report->low);
        $row = $this->get(route('categories.index'))->assertOk()->viewData('categories')->firstWhere('id', $category->id);
        $this->assertSame(1, $row->low_stock_count);
        $this->assertEqualsCanonicalizing(['RPT-LOW', 'RPT-OUT', 'RPT-ZERO'],
            $this->report('low')->viewData('data')->pluck('sku')->all());
    }
}
