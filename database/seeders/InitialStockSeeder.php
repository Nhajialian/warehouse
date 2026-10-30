<?php

namespace Database\Seeders;

use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\Seeder;

class InitialStockSeeder extends Seeder
{
    private const NOTE = 'ثبت موجودی اولیه (داده نمونه)';

    public function run(StockService $stock): void
    {
        // اگر قبلاً اجرا شده، دوباره موجودی اضافه نکن
        if (InventoryTransaction::where('notes', self::NOTE)->exists()) {
            $this->command?->info('موجودی اولیه قبلاً ثبت شده است.');
            return;
        }

        // کد کالا => تعداد. دو کالا عمداً کمتر از حداقل موجودی هستند تا هشدار کمبود دیده شود.
        $quantities = [
            'DRK-001' => 120,
            'DRK-002' => 200,
            'DRK-003' => 40,
            'FOD-001' => 150,
            'FOD-002' => 8,
            'FOD-003' => 30,
            'HYG-001' => 60,
            'HYG-002' => 15,
        ];

        $items = [];
        foreach ($quantities as $sku => $quantity) {
            $productId = Product::where('sku', $sku)->value('id');
            if ($productId) {   // اگر کالایی در فهرست نبود، رد می‌شود
                $items[] = ['product_id' => $productId, 'quantity' => $quantity];
            }
        }

        if ($items === []) {
            return;
        }

        // موجودی با «سند ورود» ثبت می‌شود، نه مستقیم؛ پس برای هر عدد، سابقه گردش هم داریم
        $manager = User::where('email', 'manager@warehouse.test')->firstOrFail();
        $document = $stock->createDocument('purchase_receipt', $items, $manager, self::NOTE);
        $stock->approve($document, $manager);
    }
}