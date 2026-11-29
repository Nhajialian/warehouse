<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * وارد کردن کاتالوگ فروشگاه (دسته‌ها، کالاها، مشخصات، عکس‌ها و موجودی اولیه) به انبار.
 *
 * داده‌ها از یک دیتابیس جداگانه خوانده می‌شوند که فایل SQL فروشگاه در آن Import شده است؛
 * یعنی فایل SQL هرگز مستقیم روی جدول‌های انبار اجرا نمی‌شود (ساختار جدول‌ها فرق دارد).
 *
 * استفاده:
 *   php artisan catalog:import pakniva_import --images=storage/app/import/pakniva/images
 */
class ImportCatalog extends Command
{
    protected $signature = 'catalog:import
        {database : نام دیتابیسی که فایل SQL فروشگاه در آن Import شده}
        {--images= : پوشه عکس‌ها (اسم هر عکس = کد کالا، مثل DSH-001.jpg)}
        {--min-stock=10 : حداقل موجودی پیش‌فرض برای هشدار کمبود}
        {--connection= : (اختیاری) نام یک اتصال آماده به‌جای ساختن اتصال از روی mysql}';

    protected $description = 'وارد کردن دسته‌ها، کالاها، مشخصات، عکس‌ها و موجودی اولیه از دیتابیس فروشگاه';

    private const NOTE = 'موجودی اولیه کاتالوگ فروشگاه (وارد شده با catalog:import)';

    // ستون‌های جدول فروشگاه => نام فارسی در مشخصات فنی (به همین ترتیب)
    private const SPECS = [
        'volume' => 'حجم',
        'weight' => 'وزن',
        'scent' => 'رایحه',
        'product_type' => 'نوع',
        'suitable_for' => 'مناسب برای',
        'country_of_origin' => 'کشور سازنده',
    ];

    public function handle(StockService $stock): int
    {
        // ---------- ۱. اتصال به دیتابیس منبع ----------
        $source = $this->option('connection') ?: 'catalog_import';
        if (! $this->option('connection')) {
            config(["database.connections.$source" => array_merge(
                config('database.connections.mysql'),
                ['database' => $this->argument('database')]
            )]);
        }
        $src = DB::connection($source);

        $categories = $src->table('categories')->orderBy('id')->get();
        $products = $src->table('products')->orderBy('sku')->get();
        $this->info("در دیتابیس منبع: {$categories->count()} دسته و {$products->count()} کالا پیدا شد.");

        // ---------- ۲. بررسی‌های ایمنی ----------
        // کالاها و دسته‌ها باید با همان شماره‌ها وارد شوند، پس انبار نباید از قبل کالا یا دسته داشته باشد
        if (Category::exists() || Product::exists()) {
            $this->error('انبار از قبل دسته یا کالا دارد. اول با «php artisan migrate:fresh --seeder=BaseSeeder» دیتابیس را خالی کن (بعد از گرفتن نسخه پشتیبان).');
            return self::FAILURE;
        }

        $manager = User::whereHas('role', fn ($q) => $q->where('name', 'warehouse_manager'))->where('is_active', true)->first();
        if (! $manager) {
            $this->error('هیچ مدیر انبار فعالی پیدا نشد؛ سند موجودی اولیه باید به نام یک مدیر انبار ثبت و تأیید شود.');
            return self::FAILURE;
        }

        $imagesDir = $this->option('images') ? base_path($this->option('images')) : null;
        if ($imagesDir && ! is_dir($imagesDir)) {
            $this->error("پوشه عکس‌ها پیدا نشد: $imagesDir");
            return self::FAILURE;
        }

        $minStock = (int) $this->option('min-stock');
        $missingImages = [];
        $stockItems = [];
        $inactiveIds = [];

        // ---------- ۳. وارد کردن، همه در یک تراکنش ----------
        DB::transaction(function () use ($categories, $products, $imagesDir, $minStock, &$missingImages, &$stockItems, &$inactiveIds, $stock, $manager) {
            // دسته‌ها با همان شماره‌ای که فروشگاه می‌شناسد
            foreach ($categories as $c) {
                Category::forceCreate([
                    'id' => $c->id,
                    'name' => $c->name,
                    'description' => $c->description,
                    'is_active' => (bool) $c->is_active,
                ]);
            }

            $bar = $this->output->createProgressBar($products->count());

            foreach ($products as $p) {
                $unit = Unit::firstOrCreate(['name' => $p->unit ?? 'عدد'], ['is_active' => true]);

                $product = Product::create([
                    'sku' => $p->sku,
                    'name' => $p->name,
                    'brand' => $p->brand,
                    'short_description' => $p->short_description,
                    'description' => $p->description,
                    'price' => $p->price,                       // ریال
                    'discount_percent' => $p->discount_percent,
                    'category_id' => $p->category_id,
                    'unit_id' => $unit->id,
                    'min_stock' => $minStock,
                    'is_active' => true,   // بعد از ثبت موجودی اولیه، وضعیت واقعی اعمال می‌شود
                ]);
                if (! $p->is_active) {
                    $inactiveIds[$product->id] = false;
                } elseif (! $product->category->is_active) {
                    $inactiveIds[$product->id] = true;   // فقط به خاطر دسته
                }

                // مشخصات فنی: ستون‌های جدا در جدول فروشگاه → جدول product_specifications انبار (فرم نرمال اول)
                $order = 0;
                foreach (self::SPECS as $column => $label) {
                    $value = trim((string) ($p->$column ?? ''));
                    if ($value !== '') {
                        $product->specifications()->create(['name' => $label, 'value' => $value, 'sort_order' => ++$order]);
                    }
                }
                foreach (json_decode($p->attributes ?? '[]', true) ?: [] as $extra) {
                    if (! empty($extra['name']) && ($extra['value'] ?? '') !== '') {
                        $product->specifications()->firstOrCreate(['name' => $extra['name']], ['value' => $extra['value'], 'sort_order' => ++$order]);
                    }
                }

                // عکس: از پوشه منبع به storage/app/public/products کپی می‌شود
                if ($imagesDir) {
                    $file = $imagesDir . DIRECTORY_SEPARATOR . basename($p->image_path ?: $p->sku . '.jpg');
                    if (is_file($file)) {
                        $path = 'products/' . basename($file);
                        Storage::disk('public')->put($path, file_get_contents($file));
                        $product->images()->create(['path' => $path, 'sort_order' => 1]);
                    } else {
                        $missingImages[] = $p->sku;
                    }
                }

                if ((int) $p->stock > 0) {
                    $stockItems[] = ['product_id' => $product->id, 'quantity' => (int) $p->stock];
                }
                $bar->advance();
            }
            $bar->finish();
            $this->newLine();

            // موجودی اولیه با «سند ورود» ثبت و تأیید می‌شود، نه مستقیم؛
            // پس برای هر عدد موجودی، رکورد گردش هم وجود دارد (مثل InitialStockSeeder)
            if ($stockItems !== []) {
                $document = $stock->createDocument('purchase_receipt', $stockItems, $manager, self::NOTE);
                $stock->approve($document, $manager);
            }

            foreach ($inactiveIds as $id => $byCategory) {
                Product::whereKey($id)->update(['is_active' => false, 'deactivated_by_category' => $byCategory]);
            }
        });

        // ---------- ۴. گزارش ----------
        $this->info('دسته‌ها: ' . Category::count() . ' · کالاها: ' . Product::count() . ' · کالاهای دارای موجودی: ' . count($stockItems));
        if ($missingImages) {
            $this->warn('عکس این کالاها پیدا نشد: ' . implode('، ', $missingImages));
        }
        $this->info('تمام شد. حالا «php artisan storage:link» را (اگر قبلاً نزده‌ای) اجرا کن تا عکس‌ها آدرس عمومی داشته باشند.');

        return self::SUCCESS;
    }
}