<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // ترتیب مهم است: UserSeeder به نقش‌ها نیاز دارد
        $this->call([
            RoleSeeder::class,
            TransactionTypeSeeder::class,
            UnitSeeder::class,
            UserSeeder::class,
        ]);
    }
}