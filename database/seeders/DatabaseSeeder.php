<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // داده‌های پایه: در همه محیط‌ها لازم‌اند. ترتیب مهم است (UserSeeder به نقش‌ها نیاز دارد)
        $this->call([
            RoleSeeder::class,
            TransactionTypeSeeder::class,
            UnitSeeder::class,
            UserSeeder::class,
        ]);

        // داده‌های نمونه: فقط برای توسعه و تست، نه روی سرور نهایی
        if (app()->environment(['local', 'testing'])) {
            $this->call([
                CategorySeeder::class,
                ProductSeeder::class,
                ApiClientSeeder::class,
                InitialStockSeeder::class,
            ]);
        }
    }
}