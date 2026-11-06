<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * فقط داده‌های پایه، بدون کالا و دسته‌های نمونه.
 * برای دیتابیسی که قرار است کالاهای واقعی (مثل کاتالوگ پاکنیوا) در آن وارد شود:
 *   php artisan migrate:fresh --seeder=BaseSeeder
 */
class BaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            TransactionTypeSeeder::class,
            UnitSeeder::class,
            UserSeeder::class,
            ApiClientSeeder::class,
        ]);
    }
}