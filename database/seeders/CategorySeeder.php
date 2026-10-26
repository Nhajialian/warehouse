<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'نوشیدنی', 'description' => 'آب معدنی، نوشابه و آبمیوه'],
            ['name' => 'خوراکی', 'description' => 'تنقلات و مواد غذایی بسته‌بندی‌شده'],
            ['name' => 'بهداشتی', 'description' => 'محصولات بهداشتی و شوینده'],
        ];

        foreach ($categories as $category) {
            Category::updateOrCreate(['name' => $category['name']], $category + ['is_active' => true]);
        }
    }
}