<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        // [sku, نام, دسته, واحد, قیمت (ریال), حداقل موجودی]
        $products = [
            ['DRK-001', 'آب معدنی ۱.۵ لیتری', 'نوشیدنی', 'بطری', 150000, 20],
            ['DRK-002', 'نوشابه ۳۰۰ میلی‌لیتری', 'نوشیدنی', 'عدد', 250000, 30],
            ['DRK-003', 'آبمیوه پرتقال ۱ لیتری', 'نوشیدنی', 'بطری', 650000, 10],
            ['FOD-001', 'بیسکویت ساقه طلایی', 'خوراکی', 'بسته', 180000, 25],
            ['FOD-002', 'چیپس ساده', 'خوراکی', 'بسته', 300000, 15],
            ['FOD-003', 'برنج ۵ کیلوگرمی', 'خوراکی', 'بسته', 4500000, 5],
            ['HYG-001', 'مایع ظرفشویی ۱ لیتری', 'بهداشتی', 'بطری', 550000, 10],
            ['HYG-002', 'دستمال کاغذی', 'بهداشتی', 'بسته', 400000, 20],
        ];

        foreach ($products as [$sku, $name, $categoryName, $unitName, $price, $minStock]) {
            Product::updateOrCreate(
                ['sku' => $sku],
                [
                    'name' => $name,
                    'description' => null,
                    'price' => $price,
                    'category_id' => Category::where('name', $categoryName)->firstOrFail()->id,
                    'unit_id' => Unit::where('name', $unitName)->firstOrFail()->id,
                    'min_stock' => $minStock,
                    'is_active' => true,
                    // موجودی اینجا صفر می‌ماند. موجودی اولیه بعداً با «سند ورود» ثبت می‌شود
                    // تا برای هر عدد موجودی، رکورد گردش هم وجود داشته باشد.
                ]
            );
        }
    }
}