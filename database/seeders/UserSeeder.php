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

        // رمز 12345678 فقط در محیط توسعه و تست؛ در بقیه محیط‌ها رمز تصادفی ساخته و یک بار نمایش داده می‌شود
        $users = [
            ['name' => 'مدیر سیستم', 'email' => 'admin@warehouse.test', 'role_id' => $admin->id],
            ['name' => 'مدیر انبار', 'email' => 'manager@warehouse.test', 'role_id' => $manager->id],
            ['name' => 'اپراتور انبار', 'email' => 'operator@warehouse.test', 'role_id' => $operator->id],
        ];
        foreach ($users as $u) {
            $password = app()->environment(['local', 'testing']) ? '12345678' : Str::random(16);

            // firstOrCreate: اجرای دوباره، رمز کاربر موجود را عوض نمی‌کند
            $user = User::firstOrCreate(
                ['email' => $u['email']],
                $u + ['password' => Hash::make($password), 'is_active' => true]
            );

            if ($user->wasRecentlyCreated && ! app()->environment(['local', 'testing'])) {
                $this->command?->warn("رمز {$u['email']} (فقط همین یک بار): {$password}");
            }
        }

        // کاربر سیستمی: صاحب اسنادی که خودکار از API ساخته می‌شوند. غیرفعال است و رمز تصادفی دارد، پس کسی نمی‌تواند با آن وارد شود.
        User::updateOrCreate(
            ['email' => 'system@warehouse.internal'],
            ['name' => 'سیستم (API)', 'role_id' => $admin->id, 'is_active' => false, 'password' => Hash::make(Str::random(40))]
        );
    }
}