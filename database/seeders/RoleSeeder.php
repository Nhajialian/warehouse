<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            ['name' => 'system_admin', 'title' => 'مدیر سیستم'],
            ['name' => 'warehouse_manager', 'title' => 'مدیر انبار'],
            ['name' => 'warehouse_operator', 'title' => 'اپراتور انبار'],
        ];

        foreach ($roles as $role) {
            // اگر قبلاً بود به‌روز می‌کند، اگر نبود می‌سازد (اجرای دوباره مشکلی نمی‌سازد)
            Role::updateOrCreate(['name' => $role['name']], $role);
        }
    }
}