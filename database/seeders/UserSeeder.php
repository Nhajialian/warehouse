<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Role::where('name', 'system_admin')->firstOrFail();
        $manager = Role::where('name', 'warehouse_manager')->firstOrFail();
        $operator = Role::where('name', 'warehouse_operator')->firstOrFail();

        // کاربرهای آزمایشی با رمز 12345678 (فقط برای محیط توسعه؛ قبل از استقرار حذف یا عوض می‌شوند)
        $users = [
            ['name' => 'مدیر سیستم', 'email' => 'admin@warehouse.test', 'role_id' => $admin->id],
            ['name' => 'مدیر انبار', 'email' => 'manager@warehouse.test', 'role_id' => $manager->id],
            ['name' => 'اپراتور انبار', 'email' => 'operator@warehouse.test', 'role_id' => $operator->id],
        ];
        foreach ($users as $u) {
            User::updateOrCreate(
                ['email' => $u['email']],
                $u + ['password' => Hash::make('12345678'), 'is_active' => true]
            );
        }

        // کاربر سیستمی: صاحب اسنادی که خودکار از API ساخته می‌شوند. غیرفعال است و رمز تصادفی دارد، پس کسی نمی‌تواند با آن وارد شود.
        User::updateOrCreate(
            ['email' => 'system@warehouse.internal'],
            ['name' => 'سیستم (API)', 'role_id' => $admin->id, 'is_active' => false, 'password' => Hash::make(Str::random(40))]
        );
    }
}